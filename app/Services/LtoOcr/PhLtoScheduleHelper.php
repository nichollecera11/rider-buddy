<?php

namespace App\Services\LtoOcr;

use Carbon\Carbon;

class PhLtoScheduleHelper
{
    /**
     * Estimate Philippine LTO registration expiry from the plate number's last two digits.
     * Last digit: 1=Jan ... 9=Sep, 0=Oct.
     * Penultimate digit: 1-3=7th, 4-6=14th, 7-8=21st, 9/0=end of month.
     */
    public static function estimateExpiryFromPlate(?string $plateNumber, ?string $orDate = null): ?string
    {
        if (! $plateNumber) {
            return null;
        }

        $digits = preg_replace('/\D+/', '', $plateNumber);
        if (! $digits || strlen($digits) < 2) {
            return null;
        }

        $lastDigit = (int) substr($digits, -1);
        $penultimateDigit = (int) substr($digits, -2, 1);

        $month = $lastDigit === 0 ? 10 : $lastDigit;

        $baseDate = self::safeParseDate($orDate) ?? now();
        $targetYear = $baseDate->year + 1;

        $monthEnd = Carbon::create($targetYear, $month, 1)->endOfMonth();
        $day = match (true) {
            $penultimateDigit >= 1 && $penultimateDigit <= 3 => 7,
            $penultimateDigit >= 4 && $penultimateDigit <= 6 => 14,
            $penultimateDigit >= 7 && $penultimateDigit <= 8 => 21,
            default => $monthEnd->day,
        };

        $candidate = Carbon::create($targetYear, $month, min($day, $monthEnd->day));

        if ($candidate->lessThanOrEqualTo(now())) {
            $candidate = $candidate->addYear();
        }

        return $candidate->toDateString();
    }

    public static function safeParseDate(?string $value): ?Carbon
    {
        if (! $value) {
            return null;
        }

        try {
            $parsed = Carbon::createFromFormat('Y-m-d', trim($value));
            return $parsed && $parsed->format('Y-m-d') === trim($value) ? $parsed : null;
        } catch (\Throwable) {
            return null;
        }
    }
}