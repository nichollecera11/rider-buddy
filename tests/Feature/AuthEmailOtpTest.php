<?php

namespace Tests\Feature;

use App\Mail\AuthOtpMail;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class AuthEmailOtpTest extends TestCase
{
    use RefreshDatabase;

    public function test_rider_can_verify_email_otp_and_register_with_verified_timestamp(): void
    {
        Mail::fake();
        config(['app.debug' => true, 'mail.default' => 'array']);

        $send = $this->postJson('/api/auth/otp/send', [
            'channel' => 'email',
            'identifier' => 'NewRider@Example.COM',
            'purpose' => 'register',
        ])
            ->assertOk()
            ->assertJsonPath('data.identifier', 'newrider@example.com');

        Mail::assertSent(AuthOtpMail::class, fn (AuthOtpMail $mail) => $mail->hasTo('newrider@example.com'));

        $otp = $send->json('data.debug_otp');
        $this->assertMatchesRegularExpression('/^\d{6}$/', (string) $otp);

        // Wrong code returns 422
        $this->postJson('/api/auth/otp/verify', [
            'channel' => 'email',
            'identifier' => 'newrider@example.com',
            'otp' => '000000',
        ])->assertStatus(422);

        // Correct code returns one-time verification token
        $verify = $this->postJson('/api/auth/otp/verify', [
            'channel' => 'email',
            'identifier' => 'newrider@example.com',
            'otp' => $otp,
        ])
            ->assertOk()
            ->assertJsonStructure(['data' => ['verification_token']]);

        $verificationToken = $verify->json('data.verification_token');

        // Register using the verified token
        $register = $this->postJson('/api/register', [
            'name' => 'Juan Rider',
            'email' => 'NewRider@Example.COM',
            'password' => 'RiderPass123',
            'password_confirmation' => 'RiderPass123',
            'email_verification_token' => $verificationToken,
        ])
            ->assertCreated()
            ->assertJsonStructure(['user', 'token']);

        $this->assertNotNull($register->json('user.email_verified_at'));
    }

    public function test_register_rejects_missing_or_invalid_email_verification_token(): void
    {
        $this->postJson('/api/register', [
            'name' => 'No Token Rider',
            'email' => 'notoken@example.com',
            'password' => 'RiderPass123',
            'password_confirmation' => 'RiderPass123',
        ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['email_verification_token']);

        $this->postJson('/api/register', [
            'name' => 'Bad Token Rider',
            'email' => 'notoken@example.com',
            'password' => 'RiderPass123',
            'password_confirmation' => 'RiderPass123',
            'email_verification_token' => str_repeat('a', 64),
        ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['email_verification_token']);
    }

    public function test_send_otp_rejects_already_registered_email_and_enforces_cooldown(): void
    {
        Mail::fake();
        User::factory()->create(['email' => 'taken@example.com']);

        $this->postJson('/api/auth/otp/send', [
            'channel' => 'email',
            'identifier' => 'TAKEN@example.com',
        ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['identifier']);

        // First send succeeds, immediate resend hits cooldown
        $this->postJson('/api/auth/otp/send', [
            'channel' => 'email',
            'identifier' => 'fresh@example.com',
        ])->assertOk();

        $this->postJson('/api/auth/otp/send', [
            'channel' => 'email',
            'identifier' => 'fresh@example.com',
        ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['identifier']);
    }

    public function test_sms_channel_returns_503_until_enabled(): void
    {
        config(['otp.sms_enabled' => false]);

        $this->postJson('/api/auth/otp/send', [
            'channel' => 'sms',
            'identifier' => '09171234567',
        ])->assertStatus(503);
    }
}