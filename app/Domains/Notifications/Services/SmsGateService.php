<?php

namespace App\Domains\Notifications\Services;

use App\Domains\Notifications\Contracts\SmsGatewayInterface;
use App\Support\PhoneNumber;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Android SMS Gateway (sms-gate.app) adapter supporting both Cloud Server
 * (https://api.sms-gate.app/3rdparty/v1/messages) and Local Server
 * (http://<phone-ip>:8080/message) modes.
 */
class SmsGateService implements SmsGatewayInterface
{
    protected string $baseUrl;
    protected string $messagePath;
    protected string $username;
    protected string $password;
    protected ?int $simNumber;
    protected int $timeout;

    public function __construct()
    {
        $this->baseUrl     = rtrim(trim((string) config('services.sms_gateway.base_url', 'https://api.sms-gate.app/3rdparty/v1')), '/');
        $this->messagePath = '/' . ltrim(trim((string) config('services.sms_gateway.message_path', '/messages')), '/');
        $this->username    = trim((string) config('services.sms_gateway.username', ''));
        $this->password    = trim((string) config('services.sms_gateway.password', ''));
        $simRaw            = config('services.sms_gateway.sim_number');
        $this->simNumber   = ($simRaw !== null && $simRaw !== '') ? (int) $simRaw : null;
        $this->timeout     = max(4, min(8, (int) config('services.sms_gateway.timeout', 6)));
    }

    /**
     * Translate low-level cURL / HTTP errors into clean, human-readable messages.
     */
    public static function formatFriendlyError(?string $rawError, ?int $statusCode = null): string
    {
        $raw = trim((string) $rawError);
        $lower = strtolower($raw);

        if ($statusCode === 401 || str_contains($lower, 'http 401') || str_contains($lower, 'unauthorized')) {
            return 'SMS gateway authentication failed. Please check gateway credentials.';
        }
        if ($statusCode === 403 || str_contains($lower, 'http 403') || str_contains($lower, 'forbidden')) {
            return 'SMS gateway denied access. Please check gateway permissions.';
        }
        if ($statusCode === 404 || str_contains($lower, 'http 404')) {
            return 'SMS gateway endpoint not found. Please verify gateway URL settings.';
        }
        if ($statusCode === 429 || str_contains($lower, 'http 429') || str_contains($lower, 'too many requests')) {
            return 'SMS gateway rate limit reached. Please wait a moment and try again.';
        }
        if (($statusCode !== null && $statusCode >= 500) || preg_match('/\bhttp 5\d\d\b/', $lower)) {
            return 'SMS gateway service is temporarily unavailable. Please retry shortly.';
        }
        if (str_contains($lower, 'curl error 6') || str_contains($lower, 'could not resolve host')) {
            return 'Unable to reach SMS gateway. Please check internet connection.';
        }
        if (str_contains($lower, 'curl error 7') || str_contains($lower, 'failed to connect') || str_contains($lower, 'connection refused')) {
            return 'SMS gateway is unreachable. Make sure the SMS Gateway server is online.';
        }
        if (str_contains($lower, 'curl error 28') || str_contains($lower, 'timed out') || str_contains($lower, 'timeout')) {
            return 'SMS gateway timed out. The server took too long to respond.';
        }
        if (str_contains($lower, 'curl error 60') || str_contains($lower, 'ssl certificate')) {
            return 'Secure connection to SMS gateway failed (SSL certificate error).';
        }
        // Android SMS Manager / carrier delivery failure reasons (from sms:failed webhook)
        if (str_contains($lower, 'radio off') || str_contains($lower, 'radio_off')) {
            return 'SMS gateway phone cellular radio is off (check Airplane Mode or SIM state).';
        }
        if (str_contains($lower, 'no service') || str_contains($lower, 'no_service')) {
            return 'No cellular network signal on the SMS gateway phone.';
        }
        if (str_contains($lower, 'generic failure') || str_contains($lower, 'generic_failure')) {
            return 'Carrier/SIM failed to send SMS (check SIM load/promo or recipient number).';
        }
        if (str_contains($lower, 'result_ril_modem_err') || str_contains($lower, 'ril_modem') || str_contains($lower, 'modem_err')) {
            return 'Carrier/SIM rejected the SMS (invalid recipient number or unsupported network).';
        }
        if (str_contains($lower, 'null pdu') || str_contains($lower, 'null_pdu')) {
            return 'SMS message payload was rejected by the SIM/carrier.';
        }
        if (str_contains($lower, 'limit exceeded') || str_contains($lower, 'too many')) {
            return 'Android SMS sending limit reached on the gateway phone.';
        }
        if ($raw === '') {
            return 'SMS delivery failed. Please check the SMS gateway and try again.';
        }

        // Strip libcurl docs links & URL noise from any other technical message
        $cleaned = preg_replace('/\s*\(see https?:\/\/[^)]+\)/i', '', $raw);
        $cleaned = preg_replace('/\s+for https?:\/\/\S+/i', '', (string) $cleaned);
        return trim((string) $cleaned) ?: 'SMS delivery failed. Please try again.';
    }

    /**
     * Send an SMS to one or multiple recipients via Android SMS Gateway.
     *
     * @param  string|array<int, string>  $recipients
     * @param  string                     $message
     * @return array{success: bool, message_id: string|null, error: string|null}
     */
    public function send(string|array $recipients, string $message): array
    {
        if ($this->baseUrl === '' || $this->username === '' || $this->password === '') {
            return [
                'success'    => false,
                'message_id' => null,
                'error'      => 'Android SMS Gateway credentials (SMS_GATEWAY_BASE_URL, SMS_GATEWAY_USERNAME, SMS_GATEWAY_PASSWORD) are not configured.',
            ];
        }

        $normalized = array_values(array_filter(array_map(
            fn ($phone) => trim((string) $phone) !== '' ? PhoneNumber::toE164((string) $phone) : null,
            (array) $recipients
        )));

        if (empty($normalized)) {
            return [
                'success'    => false,
                'message_id' => null,
                'error'      => 'No valid recipient phone numbers provided.',
            ];
        }

        $endpoint = $this->baseUrl . $this->messagePath;
        $payload  = [
            'textMessage'  => ['text' => $message],
            'phoneNumbers' => $normalized,
        ];

        if ($this->simNumber !== null && $this->simNumber > 0) {
            $payload['simNumber'] = $this->simNumber;
        }

        try {
            $response = Http::withBasicAuth($this->username, $this->password)
                ->acceptJson()
                ->asJson()
                ->connectTimeout(3)
                ->timeout($this->timeout)
                ->post($endpoint, $payload);

            // Backward compatibility fallback for older Local Server APK versions expecting `message`
            if ($response->status() === 400 && str_contains(strtolower($response->body()), 'textmessage')) {
                unset($payload['textMessage']);
                $payload['message'] = $message;
                $response = Http::withBasicAuth($this->username, $this->password)
                    ->acceptJson()
                    ->asJson()
                    ->connectTimeout(3)
                    ->timeout($this->timeout)
                    ->post($endpoint, $payload);
            }

            if ($response->successful()) {
                $messageId = $response->json('id') ?? $response->json('messageId');

                return [
                    'success'    => true,
                    'message_id' => $messageId !== null ? (string) $messageId : null,
                    'error'      => null,
                ];
            }

            Log::error('[SmsGate] Send failed', [
                'endpoint' => $endpoint,
                'status'   => $response->status(),
                'body'     => $response->body(),
            ]);

            $rawError = $response->json('message') ?? "HTTP {$response->status()}";

            return [
                'success'    => false,
                'message_id' => null,
                'error'      => self::formatFriendlyError((string) $rawError, $response->status()),
            ];
        } catch (\Throwable $e) {
            Log::error('[SmsGate] Exception', [
                'endpoint' => $endpoint,
                'message'  => $e->getMessage(),
            ]);

            return [
                'success'    => false,
                'message_id' => null,
                'error'      => self::formatFriendlyError($e->getMessage()),
            ];
        }
    }

    /**
     * Query per-recipient delivery status for a message directly from Android SMS Gateway
     * (GET /message/{id} or /messages/{id}) as a fallback when webhooks are missed.
     *
     * @return array{success: bool, recipients: array<int, array{phoneNumber: string, state: string, error: ?string}>, state: ?string}
     */
    public function getMessageStatus(string $messageId): array
    {
        if ($this->baseUrl === '' || $this->username === '' || $this->password === '' || trim($messageId) === '') {
            return ['success' => false, 'recipients' => [], 'state' => null];
        }

        $endpoint = $this->baseUrl . $this->messagePath . '/' . urlencode(trim($messageId));

        try {
            $response = Http::withBasicAuth($this->username, $this->password)
                ->acceptJson()
                ->connectTimeout(2)
                ->timeout(3)
                ->get($endpoint);

            if (!$response->successful()) {
                return ['success' => false, 'recipients' => [], 'state' => null];
            }

            $data = $response->json();
            $recipients = [];
            foreach ((array) ($data['recipients'] ?? []) as $r) {
                if (!is_array($r) || empty($r['phoneNumber'])) {
                    continue;
                }
                $recipients[] = [
                    'phoneNumber' => (string) $r['phoneNumber'],
                    'state'       => strtolower((string) ($r['state'] ?? '')),
                    'error'       => isset($r['error']) ? (string) $r['error'] : null,
                ];
            }

            return [
                'success'    => true,
                'recipients' => $recipients,
                'state'      => isset($data['state']) ? strtolower((string) $data['state']) : null,
            ];
        } catch (\Throwable) {
            return ['success' => false, 'recipients' => [], 'state' => null];
        }
    }
}
