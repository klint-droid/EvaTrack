<?php

namespace App\Domains\Authentication\Controllers;

use App\Domains\Authentication\Services\PasswordResetOtpService;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ForgotPasswordController extends Controller
{
    public function __construct(
        protected PasswordResetOtpService $passwordResetService,
    ) {}

    /**
     * Step 1: Lookup user account and return available OTP channels (mobile / email).
     */
    public function lookup(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'identifier' => 'required|string|max:255',
        ]);

        $result = $this->passwordResetService->lookupAccount($validated['identifier']);

        return response()->json($result['data'], $result['status']);
    }

    /**
     * Step 2: Generate and send a 6-digit OTP via Mobile SMS or Email.
     */
    public function sendOtp(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'user_id' => 'required|string',
            'channel' => 'required|in:sms,email',
        ]);

        $result = $this->passwordResetService->sendOtp(
            $validated['user_id'],
            $validated['channel']
        );

        return response()->json($result['data'], $result['status']);
    }

    /**
     * Step 3: Verify the 6-digit OTP and issue a short-lived password reset token.
     */
    public function verifyOtp(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'user_id' => 'required|string',
            'otp'     => 'required|digits:6',
        ]);

        $result = $this->passwordResetService->verifyOtp(
            $validated['user_id'],
            $validated['otp']
        );

        return response()->json($result['data'], $result['status']);
    }

    /**
     * Step 4: Reset the user's password using the verified reset token.
     */
    public function resetPassword(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'user_id'     => 'required|string',
            'reset_token' => 'required|string',
            'password'    => 'required|string|min:8|confirmed',
        ]);

        $result = $this->passwordResetService->resetPassword(
            $validated['user_id'],
            $validated['reset_token'],
            $validated['password']
        );

        return response()->json($result['data'], $result['status']);
    }
}
