<?php

namespace App\Services;

use App\Contracts\SmsOtpGateway;
use App\Mail\AuthOtpMail;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class AuthOtpService
{
    public function __construct(
        private readonly SmsOtpGateway $smsGateway,
    ) {}

    public function normalizeIdentifier(string $channel, string $identifier): string
    {
        $trimmed = trim($identifier);

        if ($channel === 'email') {
            return strtolower($trimmed);
        }

        // Normalize PH mobile numbers to 09XXXXXXXXX for future SMS OTP
        $digits = preg_replace('/\D+/', '', $trimmed) ?? '';
        if (str_starts_with($digits, '63') && strlen($digits) === 12) {
            return '0' . substr($digits, 2);
        }

        return $digits;
    }

    public function send(string $channel, string $identifier, string $purpose = 'register'): array
    {
        $normalized = $this->normalizeIdentifier($channel, $identifier);
        $cooldownKey = $this->cooldownKey($channel, $normalized, $purpose);

        if ($expiresAt = Cache::get($cooldownKey)) {
            $remaining = max(1, (int) ($expiresAt - now()->timestamp));
            throw ValidationException::withMessages([
                'identifier' => ["Please wait {$remaining} seconds before requesting another code."],
            ]);
        }

        $otp = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
        $ttlMinutes = max(1, (int) config('otp.ttl_minutes', 10));
        $cooldownSeconds = max(10, (int) config('otp.resend_cooldown_seconds', 60));
        $maxAttempts = max(1, (int) config('otp.max_attempts', 5));

        $otpKey = $this->otpKey($channel, $normalized, $purpose);

        Cache::put($otpKey, [
            'hash' => Hash::make($otp),
            'attempts' => 0,
            'max_attempts' => $maxAttempts,
            'expires_at' => now()->addMinutes($ttlMinutes)->timestamp,
        ], now()->addMinutes($ttlMinutes));

        Cache::put(
            $cooldownKey,
            now()->addSeconds($cooldownSeconds)->timestamp,
            now()->addSeconds($cooldownSeconds)
        );

        if ($channel === 'email') {
            Mail::to($normalized)->send(new AuthOtpMail($otp, $ttlMinutes, $purpose));
        } else {
            $this->smsGateway->send(
                $normalized,
                "Your Rider Buddy verification code is {$otp}. Valid for {$ttlMinutes} minutes."
            );
        }

        $result = [
            'channel' => $channel,
            'identifier' => $normalized,
            'expires_in_seconds' => $ttlMinutes * 60,
            'resend_after_seconds' => $cooldownSeconds,
        ];

        // Expose debug_otp ONLY during local/testing with non-SMTP mailers (never in production)
        $isNonLiveMailer = in_array(config('mail.default'), ['log', 'array'], true);
        if (config('app.debug') && !app()->isProduction() && ($channel === 'sms' || $isNonLiveMailer)) {
            $result['debug_otp'] = $otp;
        }

        return $result;
    }

    public function verify(string $channel, string $identifier, string $otp, string $purpose = 'register'): array
    {
        $normalized = $this->normalizeIdentifier($channel, $identifier);
        $otpKey = $this->otpKey($channel, $normalized, $purpose);
        $record = Cache::get($otpKey);

        if (!is_array($record) || empty($record['hash'])) {
            throw ValidationException::withMessages([
                'otp' => ['Verification code has expired or was not requested.'],
            ]);
        }

        if (!Hash::check(trim($otp), $record['hash'])) {
            $attempts = ((int) ($record['attempts'] ?? 0)) + 1;
            $maxAttempts = (int) ($record['max_attempts'] ?? 5);

            if ($attempts >= $maxAttempts) {
                Cache::forget($otpKey);
                throw ValidationException::withMessages([
                    'otp' => ['Too many invalid attempts. Please request a new code.'],
                ]);
            }

            $remainingSeconds = max(1, ((int) ($record['expires_at'] ?? now()->timestamp)) - now()->timestamp);
            $record['attempts'] = $attempts;
            Cache::put($otpKey, $record, now()->addSeconds($remainingSeconds));

            $left = $maxAttempts - $attempts;
            throw ValidationException::withMessages([
                'otp' => ["Invalid verification code. {$left} attempt(s) remaining."],
            ]);
        }

        Cache::forget($otpKey);
        Cache::forget($this->cooldownKey($channel, $normalized, $purpose));

        $plainToken = Str::random(64);
        $tokenTtlMinutes = max(5, (int) config('otp.verified_token_ttl_minutes', 15));

        Cache::put(
            $this->verifiedKey($channel, $normalized, $purpose),
            Hash::make($plainToken),
            now()->addMinutes($tokenTtlMinutes)
        );

        return [
            'channel' => $channel,
            'identifier' => $normalized,
            'verification_token' => $plainToken,
            'expires_in_seconds' => $tokenTtlMinutes * 60,
        ];
    }

    public function assertVerificationToken(
        string $channel,
        string $identifier,
        string $purpose,
        string $token,
        string $errorField = 'email_verification_token',
    ): void {
        $normalized = $this->normalizeIdentifier($channel, $identifier);
        $cachedHash = Cache::get($this->verifiedKey($channel, $normalized, $purpose));

        if (!is_string($cachedHash) || !Hash::check($token, $cachedHash)) {
            $message = $purpose === 'reset_password'
                ? 'Password reset session expired or is invalid. Please request a new code.'
                : 'Email verification expired or is invalid. Please verify your email again.';

            throw ValidationException::withMessages([
                $errorField => [$message],
            ]);
        }
    }

    public function forgetVerificationToken(string $channel, string $identifier, string $purpose): void
    {
        $normalized = $this->normalizeIdentifier($channel, $identifier);
        Cache::forget($this->verifiedKey($channel, $normalized, $purpose));
    }

    private function hashIdentifier(string $normalized): string
    {
        return hash('sha256', $normalized);
    }

    private function otpKey(string $channel, string $normalized, string $purpose): string
    {
        return "auth_otp:code:{$purpose}:{$channel}:" . $this->hashIdentifier($normalized);
    }

    private function cooldownKey(string $channel, string $normalized, string $purpose): string
    {
        return "auth_otp:cooldown:{$purpose}:{$channel}:" . $this->hashIdentifier($normalized);
    }

    private function verifiedKey(string $channel, string $normalized, string $purpose): string
    {
        return "auth_otp:verified:{$purpose}:{$channel}:" . $this->hashIdentifier($normalized);
    }
}