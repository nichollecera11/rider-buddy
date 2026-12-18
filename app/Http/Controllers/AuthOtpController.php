<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\AuthOtpService;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class AuthOtpController extends Controller
{
    public function __construct(
        private readonly AuthOtpService $otpService,
    ) {}

    public function send(Request $request)
    {
        $channel = strtolower((string) $request->input('channel', 'email'));

        if ($channel === 'sms' && !config('otp.sms_enabled')) {
            return response()->json([
                'message' => 'Phone SMS verification is coming soon. Please verify with your email address for now.',
            ], 503);
        }

        $validated = $request->validate([
            'channel' => ['required', Rule::in(['email', 'sms'])],
            'purpose' => ['sometimes', Rule::in(['register', 'reset_password'])],
            'identifier' => $channel === 'email'
                ? ['required', 'string', 'email', 'max:255']
                : ['required', 'string', 'regex:/^(\+?63|0)9\d{9}$/'],
        ]);

        $purpose = $validated['purpose'] ?? 'register';
        $normalized = $this->otpService->normalizeIdentifier($channel, $validated['identifier']);

        if ($channel === 'email') {
            $existingUser = User::where('email', $normalized)->first();

            if ($purpose === 'register' && $existingUser) {
                return response()->json([
                    'message' => 'This email address is already registered.',
                    'errors' => [
                        'identifier' => ['This email address is already registered.'],
                    ],
                ], 422);
            }

            if ($purpose === 'reset_password') {
                if (!$existingUser) {
                    return response()->json([
                        'message' => 'No account found with this email address.',
                        'errors' => [
                            'identifier' => ['No account found with this email address.'],
                        ],
                    ], 422);
                }

                if ($existingUser->is_banned) {
                    return response()->json([
                        'message' => 'Your account has been banned.',
                    ], 403);
                }
            }
        }

        $data = $this->otpService->send($channel, $normalized, $purpose);

        $message = match (true) {
            $channel === 'sms' => 'Verification code sent via SMS.',
            $purpose === 'reset_password' => 'Password reset code sent to your email address.',
            default => 'Verification code sent to your email address.',
        };

        return response()->json([
            'status' => 'success',
            'message' => $message,
            'data' => $data,
        ], 200);
    }

    public function verify(Request $request)
    {
        $validated = $request->validate([
            'channel' => ['required', Rule::in(['email', 'sms'])],
            'purpose' => ['sometimes', Rule::in(['register', 'reset_password'])],
            'identifier' => ['required', 'string', 'max:255'],
            'otp' => ['required', 'digits:6'],
        ]);

        $purpose = $validated['purpose'] ?? 'register';
        $data = $this->otpService->verify(
            $validated['channel'],
            $validated['identifier'],
            $validated['otp'],
            $purpose
        );

        return response()->json([
            'status' => 'success',
            'message' => 'Verification successful.',
            'data' => $data,
        ], 200);
    }
}