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
    ) {
    }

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
            'purpose' => ['sometimes', Rule::in(['register'])],
            'identifier' => $channel === 'email'
                ? ['required', 'string', 'email', 'max:255']
                : ['required', 'string', 'regex:/^(\+?63|0)9\d{9}$/'],
        ]);

        $purpose = $validated['purpose'] ?? 'register';
        $normalized = $this->otpService->normalizeIdentifier($channel, $validated['identifier']);

        if ($purpose === 'register' && $channel === 'email') {
            if (User::whereRaw('LOWER(email) = ?', [$normalized])->exists()) {
                return response()->json([
                    'message' => 'This email address is already registered.',
                    'errors' => [
                        'identifier' => ['This email address is already registered.'],
                    ],
                ], 422);
            }
        }

        $data = $this->otpService->send($channel, $normalized, $purpose);

        return response()->json([
            'status' => 'success',
            'message' => $channel === 'email'
                ? 'Verification code sent to your email address.'
                : 'Verification code sent via SMS.',
            'data' => $data,
        ], 200);
    }

    public function verify(Request $request)
    {
        $validated = $request->validate([
            'channel' => ['required', Rule::in(['email', 'sms'])],
            'purpose' => ['sometimes', Rule::in(['register'])],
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