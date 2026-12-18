<?php

namespace App\Services;

use Carbon\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

class MechanicPhoneOtpService
{
    public const OTP_TTL_SECONDS = 600;        // 10 minutes
    public const VERIFIED_TTL_SECONDS = 3600;  // 60 minutes
    public const MAX_ATTEMPTS = 5;

    public function normalizePhone(string $phone): string
    {
        $digits = preg_replace('/\D+/', '', $phone) ?? '';

        if (str_starts_with($digits, '63') && strlen($digits) === 12) {
            return '0' . substr($digits, 2);
        }

        return $digits;
    }

    public function send(int $userId, string $contactNumber): array
    {
        $normalized = $this->normalizePhone($contactNumber);
        $otp = (string) random_int(100000, 999999);

        Cache::put($this->otpCacheKey($userId), [
            'contact_number' => $normalized,
            'otp_hash' => Hash::make($otp),
            'attempts' => 0,
            'expires_at' => now()->addSeconds(self::OTP_TTL_SECONDS)->toIso8601String(),
        ], self::OTP_TTL_SECONDS);

        // Hook in Semaphore / Twilio / Vonage here when ready for live SMS
        Log::info("Mechanic application OTP generated for user #{$userId}", [
            'contact_number' => $normalized,
            'otp' => app()->isProduction() ? '[REDACTED]' : $otp,
        ]);

        return [
            'contact_number' => $normalized,
            'expires_in' => self::OTP_TTL_SECONDS,
            'otp' => $otp,
        ];
    }

    public function verify(int $userId, string $contactNumber, string $otp): array
    {
        $normalized = $this->normalizePhone($contactNumber);
        $key = $this->otpCacheKey($userId);
        $record = Cache::get($key);

        if (!$record || ($record['contact_number'] ?? null) !== $normalized) {
            return [
                'verified' => false,
                'message' => 'OTP expired or not found. Please request a new code.',
            ];
        }

        if (($record['attempts'] ?? 0) >= self::MAX_ATTEMPTS) {
            Cache::forget($key);
            return [
                'verified' => false,
                'message' => 'Too many invalid OTP attempts. Please request a new code.',
            ];
        }

        if (!Hash::check($otp, $record['otp_hash'])) {
            $record['attempts'] = ($record['attempts'] ?? 0) + 1;
            Cache::put($key, $record, self::OTP_TTL_SECONDS);

            return [
                'verified' => false,
                'message' => 'Invalid OTP code. Please try again.',
            ];
        }

        Cache::forget($key);

        $token = Str::random(64);
        $verifiedAt = now();

        Cache::put($this->verifiedCacheKey($userId), [
            'contact_number' => $normalized,
            'token_hash' => hash('sha256', $token),
            'verified_at' => $verifiedAt->toIso8601String(),
        ], self::VERIFIED_TTL_SECONDS);

        return [
            'verified' => true,
            'contact_number' => $normalized,
            'phone_verification_token' => $token,
            'verified_at' => $verifiedAt->toIso8601String(),
        ];
    }

    public function getVerifiedTimestamp(int $userId, string $contactNumber, ?string $token): ?Carbon
    {
        if (!$token) {
            return null;
        }

        $record = Cache::get($this->verifiedCacheKey($userId));

        if (!$record) {
            return null;
        }

        $normalized = $this->normalizePhone($contactNumber);

        if (
            ($record['contact_number'] ?? null) !== $normalized ||
            !hash_equals($record['token_hash'] ?? '', hash('sha256', $token))
        ) {
            return null;
        }

        return Carbon::parse($record['verified_at']);
    }

    public function clearVerification(int $userId): void
    {
        Cache::forget($this->verifiedCacheKey($userId));
    }

    private function otpCacheKey(int $userId): string
    {
        return "mechanic_apply_otp:{$userId}";
    }

    private function verifiedCacheKey(int $userId): string
    {
        return "mechanic_apply_phone_verified:{$userId}";
    }
}