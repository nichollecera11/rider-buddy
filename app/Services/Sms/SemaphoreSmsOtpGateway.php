<?php

namespace App\Services\Sms;

use App\Contracts\SmsOtpGateway;
use Illuminate\Support\Facades\Http;
use RuntimeException;

class SemaphoreSmsOtpGateway implements SmsOtpGateway
{
    public function send(string $phoneNumber, string $message): void
    {
        $apiKey = config('otp.semaphore.api_key');

        if (blank($apiKey)) {
            throw new RuntimeException('SEMAPHORE_API_KEY is not configured.');
        }

        $response = Http::asForm()
            ->timeout(10)
            ->post(config('otp.semaphore.endpoint'), [
                'apikey' => $apiKey,
                'number' => $phoneNumber,
                'message' => $message,
                'sendername' => config('otp.semaphore.sender_name'),
            ]);

        if ($response->failed()) {
            throw new RuntimeException('Semaphore SMS delivery failed: ' . $response->body());
        }
    }
}