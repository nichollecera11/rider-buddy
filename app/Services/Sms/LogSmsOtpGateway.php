<?php

namespace App\Services\Sms;

use App\Contracts\SmsOtpGateway;
use Illuminate\Support\Facades\Log;

class LogSmsOtpGateway implements SmsOtpGateway
{
    public function send(string $phoneNumber, string $message): void
    {
        Log::info('[SMS OTP - LOG DRIVER]', [
            'phone' => $phoneNumber,
            'message' => $message,
        ]);
    }
}