<?php

namespace App\Contracts;

interface SmsOtpGateway
{
    public function send(string $phoneNumber, string $message): void;
}