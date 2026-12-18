<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class AuthOtpMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(
        public readonly string $otp,
        public readonly int $ttlMinutes,
        public readonly string $purpose = 'register',
    ) {}

    public function envelope(): Envelope
    {
        $subject = match ($this->purpose) {
            'reset_password' => 'Rider Buddy Password Reset Code',
            default => 'Your Rider Buddy Verification Code',
        };

        return new Envelope(subject: $subject);
    }

    public function content(): Content
    {
        return new Content(
            view: 'emails.auth-otp',
        );
    }
}