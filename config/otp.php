<?php

return [
    'ttl_minutes' => (int) env('AUTH_OTP_TTL_MINUTES', 10),
    'resend_cooldown_seconds' => (int) env('AUTH_OTP_COOLDOWN_SECONDS', 60),
    'max_attempts' => (int) env('AUTH_OTP_MAX_ATTEMPTS', 5),
    'verified_token_ttl_minutes' => (int) env('AUTH_OTP_VERIFIED_TOKEN_TTL_MINUTES', 15),

    // SMS channel stays safely disabled until you are ready to load Semaphore PH credits
    'sms_enabled' => (bool) env('SMS_OTP_ENABLED', false),
    'sms_driver' => env('SMS_OTP_DRIVER', 'log'), // 'log' | 'semaphore'

    'semaphore' => [
        'api_key' => env('SEMAPHORE_API_KEY'),
        'sender_name' => env('SEMAPHORE_SENDER_NAME', 'RiderBuddy'),
        'endpoint' => env('SEMAPHORE_OTP_ENDPOINT', 'https://api.semaphore.co/api/v4/otp'),
    ],
];