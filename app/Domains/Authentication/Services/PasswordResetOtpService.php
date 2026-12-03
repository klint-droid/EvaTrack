<?php

namespace App\Domains\Authentication\Services;

use App\Domains\Authentication\Models\User;
use App\Domains\Notifications\Contracts\SmsGatewayInterface;
use App\Support\PhoneNumber;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;

/**
 * Orchestrates account lookup, OTP generation/delivery, verification, and password reset.
 */
class PasswordResetOtpService
{
    private const OTP_TTL_MINUTES = 10;
    private const MAX_OTP_ATTEMPTS = 5;

    public function __construct(
        protected SmsGatewayInterface $sms,
    ) {}

    /**
     * Find an active user by User ID, mobile number variants, or email address.
     */
    public function findUserByIdentifier(string $identifier): ?User
    {
        $trimmed = trim($identifier);

        return User::query()
            ->where(function ($query) use ($trimmed) {
                $query->where('user_id', $trimmed)
                    ->orWhereIn('contact_number', PhoneNumber::variants($trimmed))
                    ->orWhere('email', $trimmed);
            })
            ->first();
    }

    /**
     * Lookup account and available masked OTP delivery channels.
     *
     * @return array{status: int, data: array<string, mixed>}
     */
    public function lookupAccount(string $identifier): array
    {
        $user = $this->findUserByIdentifier($identifier);

        if (!$user) {
            return [
                'status' => 404,
                'data'   => [
                    'message' => 'No active user account found matching that User ID, mobile number, or email.',
                ],
            ];
        }

        $hasMobile = !empty(trim((string) $user->contact_number));
        $hasEmail  = !empty(trim((string) $user->email)) && filter_var($user->email, FILTER_VALIDATE_EMAIL);

        if (!$hasMobile && !$hasEmail) {
            return [
                'status' => 422,
                'data'   => [
                    'message' => 'This account does not have a registered mobile number or email address. Please contact your Super Admin to reset your password.',
                ],
            ];
        }

        return [
            'status' => 200,
            'data'   => [
                'user_id'       => $user->user_id,
                'name'          => $user->name ?: $user->user_id,
                'has_mobile'    => $hasMobile,
                'masked_mobile' => $hasMobile ? PhoneNumber::maskMobile($user->contact_number) : null,
                'has_email'     => $hasEmail,
                'masked_email'  => $hasEmail ? PhoneNumber::maskEmail($user->email) : null,
            ],
        ];
    }

    /**
     * Generate a 6-digit OTP, cache its hash, and deliver via SMS or Email.
     *
     * @return array{status: int, data: array<string, mixed>}
     */
    public function sendOtp(string $userId, string $channel): array
    {
        $user = User::where('user_id', $userId)->first();

        if (!$user) {
            return ['status' => 404, 'data' => ['message' => 'User account not found.']];
        }

        if ($channel === 'sms' && empty(trim((string) $user->contact_number))) {
            return [
                'status' => 422,
                'data'   => ['message' => 'No mobile number is registered for this account.'],
            ];
        }

        if ($channel === 'email' && (empty(trim((string) $user->email)) || !filter_var($user->email, FILTER_VALIDATE_EMAIL))) {
            return [
                'status' => 422,
                'data'   => ['message' => 'No valid email address is registered for this account.'],
            ];
        }

        $otp = (string) random_int(100000, 999999);
        $cacheKey = $this->otpCacheKey($user->user_id);

        Cache::store('file')->put($cacheKey, [
            'otp_hash' => Hash::make($otp),
            'channel'  => $channel,
            'attempts' => 0,
        ], now()->addMinutes(self::OTP_TTL_MINUTES));

        Log::info("[ForgotPassword] OTP generated for {$user->user_id} via {$channel}", [
            'user_id' => $user->user_id,
            'channel' => $channel,
            'otp'     => $otp,
        ]);

        return $channel === 'sms'
            ? $this->dispatchSmsOtp($user, $otp)
            : $this->dispatchEmailOtp($user, $otp);
    }

    /**
     * Verify a 6-digit OTP and issue a short-lived password reset token.
     *
     * @return array{status: int, data: array<string, mixed>}
     */
    public function verifyOtp(string $userId, string $otp): array
    {
        $cacheKey = $this->otpCacheKey($userId);
        $cached = Cache::store('file')->get($cacheKey);

        if (!$cached) {
            return [
                'status' => 422,
                'data'   => ['message' => 'OTP code has expired or was not found. Please request a new code.'],
            ];
        }

        if (($cached['attempts'] ?? 0) >= self::MAX_OTP_ATTEMPTS) {
            Cache::store('file')->forget($cacheKey);
            return [
                'status' => 429,
                'data'   => ['message' => 'Too many invalid attempts. Please request a new OTP code.'],
            ];
        }

        if (!Hash::check($otp, $cached['otp_hash'])) {
            $cached['attempts'] = ($cached['attempts'] ?? 0) + 1;
            Cache::store('file')->put($cacheKey, $cached, now()->addMinutes(self::OTP_TTL_MINUTES));

            return [
                'status' => 422,
                'data'   => ['message' => 'Invalid OTP code. Please check the 6-digit code and try again.'],
            ];
        }

        Cache::store('file')->forget($cacheKey);

        $resetToken = Str::random(48);
        Cache::store('file')->put(
            $this->resetTokenCacheKey($userId),
            Hash::make($resetToken),
            now()->addMinutes(self::OTP_TTL_MINUTES)
        );

        return [
            'status' => 200,
            'data'   => [
                'verified'    => true,
                'reset_token' => $resetToken,
                'message'     => 'OTP verified successfully. You may now set your new password.',
            ],
        ];
    }

    /**
     * Reset the user's password using a verified reset token and revoke existing API tokens.
     *
     * @return array{status: int, data: array<string, mixed>}
     */
    public function resetPassword(string $userId, string $resetToken, string $newPassword): array
    {
        $tokenKey = $this->resetTokenCacheKey($userId);
        $hashedToken = Cache::store('file')->get($tokenKey);

        if (!$hashedToken || !Hash::check($resetToken, $hashedToken)) {
            return [
                'status' => 422,
                'data'   => ['message' => 'Your password reset session has expired. Please start over.'],
            ];
        }

        $user = User::where('user_id', $userId)->first();
        if (!$user) {
            return ['status' => 404, 'data' => ['message' => 'User account not found.']];
        }

        $user->password = Hash::make($newPassword);
        $user->save();

        $user->tokens()->delete();
        Cache::store('file')->forget($tokenKey);

        return [
            'status' => 200,
            'data'   => [
                'message' => 'Your password has been reset successfully. You can now sign in with your new password.',
            ],
        ];
    }

    /**
     * @return array{status: int, data: array<string, mixed>}
     */
    private function dispatchSmsOtp(User $user, string $otp): array
    {
        $e164 = PhoneNumber::toE164($user->contact_number);
        $smsMessage = "[EvaTrack] Your password reset OTP code is: {$otp}. It expires in 10 minutes. Do not share this code with anyone.";

        $result = $this->sms->send($e164, $smsMessage);
        if (!$result['success'] && $e164 !== $user->contact_number) {
            $result = $this->sms->send($user->contact_number, $smsMessage);
        }

        if (!$result['success']) {
            return [
                'status' => 502,
                'data'   => [
                    'message' => 'Unable to send SMS OTP at the moment (' . ($result['error'] ?? 'Gateway error') . '). Please try Email OTP if available or try again shortly.',
                ],
            ];
        }

        return [
            'status' => 200,
            'data'   => [
                'message'            => 'A 6-digit OTP code has been sent to your mobile number.',
                'channel'            => 'sms',
                'destination_masked' => PhoneNumber::maskMobile($user->contact_number),
                'expires_in'         => self::OTP_TTL_MINUTES * 60,
            ],
        ];
    }

    /**
     * @return array{status: int, data: array<string, mixed>}
     */
    private function dispatchEmailOtp(User $user, string $otp): array
    {
        try {
            $name = e($user->name ?: $user->user_id);
            $html = "
                <div style=\"font-family: Inter, -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, sans-serif; max-width: 480px; margin: 0 auto; padding: 28px; border: 1px solid #e2e8f0; border-radius: 16px; background: #ffffff; color: #0f172a;\">
                    <h2 style=\"margin: 0 0 8px; font-size: 20px; font-weight: 800; color: #1e3a8a;\">EvaTrack Password Reset</h2>
                    <p style=\"margin: 0 0 18px; font-size: 13px; color: #475569; line-height: 1.6;\">
                        Hello <strong>{$name}</strong> (<code>{$user->user_id}</code>),<br/>
                        Use the 6-digit verification code below to reset your EvaTrack account password:
                    </p>
                    <div style=\"background: #f8fafc; border: 1px solid #cbd5e1; border-radius: 12px; padding: 18px; text-align: center; margin-bottom: 18px;\">
                        <span style=\"font-size: 28px; font-weight: 900; letter-spacing: 8px; color: #2563eb; font-family: monospace;\">{$otp}</span>
                    </div>
                    <p style=\"margin: 0; font-size: 12px; color: #64748b; line-height: 1.5;\">
                        This code is valid for <strong>10 minutes</strong>. If you did not request a password reset, you can safely ignore this email.
                    </p>
                </div>
            ";

            Mail::html($html, function ($message) use ($user) {
                $message->to($user->email, $user->name ?: $user->user_id)
                    ->subject('[EvaTrack] Your Password Reset OTP Code');
            });
        } catch (\Throwable $e) {
            Log::error('[ForgotPassword] Mail send failed', [
                'user_id' => $user->user_id,
                'error'   => $e->getMessage(),
            ]);

            return [
                'status' => 502,
                'data'   => [
                    'message' => 'Unable to send Email OTP (' . $e->getMessage() . '). Please try Mobile SMS OTP if available or check mail configuration.',
                ],
            ];
        }

        return [
            'status' => 200,
            'data'   => [
                'message'            => 'A 6-digit OTP code has been sent to your email address.',
                'channel'            => 'email',
                'destination_masked' => PhoneNumber::maskEmail($user->email),
                'expires_in'         => self::OTP_TTL_MINUTES * 60,
            ],
        ];
    }

    private function otpCacheKey(string $userId): string
    {
        return "pwd_reset_otp:{$userId}";
    }

    private function resetTokenCacheKey(string $userId): string
    {
        return "pwd_reset_token:{$userId}";
    }
}
