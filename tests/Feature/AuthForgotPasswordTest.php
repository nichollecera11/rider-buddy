<?php

namespace Tests\Feature;

use App\Mail\AuthOtpMail;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class AuthForgotPasswordTest extends TestCase
{
    use RefreshDatabase;

    public function test_user_can_reset_password_via_email_otp_and_old_tokens_are_revoked(): void
    {
        Mail::fake();
        config(['app.debug' => true, 'mail.default' => 'array']);

        $user = User::factory()->create([
            'email' => 'rider.reset@example.com',
            'password' => Hash::make('OldPassword123'),
        ]);

        // Create an existing session token that must be invalidated after reset
        $user->createToken('old-device');
        $this->assertSame(1, $user->tokens()->count());

        $send = $this->postJson('/api/auth/otp/send', [
            'channel' => 'email',
            'identifier' => 'Rider.Reset@Example.COM',
            'purpose' => 'reset_password',
        ])
            ->assertOk()
            ->assertJsonPath('data.identifier', 'rider.reset@example.com');

        Mail::assertSent(AuthOtpMail::class, function (AuthOtpMail $mail) {
            return $mail->hasTo('rider.reset@example.com') && $mail->purpose === 'reset_password';
        });

        $otp = (string) $send->json('data.debug_otp');

        $verify = $this->postJson('/api/auth/otp/verify', [
            'channel' => 'email',
            'identifier' => 'rider.reset@example.com',
            'purpose' => 'reset_password',
            'otp' => $otp,
        ])
            ->assertOk()
            ->assertJsonStructure(['data' => ['verification_token']]);

        $resetToken = $verify->json('data.verification_token');

        $this->postJson('/api/auth/password/reset', [
            'email' => 'Rider.Reset@Example.COM',
            'reset_token' => $resetToken,
            'password' => 'NewSecurePass123',
            'password_confirmation' => 'NewSecurePass123',
        ])->assertOk();

        // All old Sanctum tokens revoked
        $this->assertSame(0, $user->fresh()->tokens()->count());

        // Old password fails, new password succeeds
        $this->postJson('/api/login', [
            'email' => 'rider.reset@example.com',
            'password' => 'OldPassword123',
        ])->assertStatus(401);

        $this->postJson('/api/login', [
            'email' => 'rider.reset@example.com',
            'password' => 'NewSecurePass123',
        ])->assertOk()->assertJsonStructure(['user', 'token']);

        // Token cannot be reused
        $this->postJson('/api/auth/password/reset', [
            'email' => 'rider.reset@example.com',
            'reset_token' => $resetToken,
            'password' => 'AnotherPass123',
            'password_confirmation' => 'AnotherPass123',
        ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['reset_token']);
    }

    public function test_reset_otp_rejects_unregistered_and_banned_accounts(): void
    {
        Mail::fake();

        $this->postJson('/api/auth/otp/send', [
            'channel' => 'email',
            'identifier' => 'ghost@example.com',
            'purpose' => 'reset_password',
        ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['identifier']);

        User::factory()->create([
            'email' => 'banned@example.com',
            'is_banned' => true,
        ]);

        $this->postJson('/api/auth/otp/send', [
            'channel' => 'email',
            'identifier' => 'banned@example.com',
            'purpose' => 'reset_password',
        ])->assertStatus(403);
    }

    public function test_register_verification_token_cannot_reset_password(): void
    {
        Mail::fake();
        config(['app.debug' => true, 'mail.default' => 'array']);

        $send = $this->postJson('/api/auth/otp/send', [
            'channel' => 'email',
            'identifier' => 'cross@example.com',
            'purpose' => 'register',
        ])->assertOk();

        $verify = $this->postJson('/api/auth/otp/verify', [
            'channel' => 'email',
            'identifier' => 'cross@example.com',
            'purpose' => 'register',
            'otp' => (string) $send->json('data.debug_otp'),
        ])->assertOk();

        User::factory()->create(['email' => 'cross@example.com']);

        $this->postJson('/api/auth/password/reset', [
            'email' => 'cross@example.com',
            'reset_token' => $verify->json('data.verification_token'),
            'password' => 'HijackedPass123',
            'password_confirmation' => 'HijackedPass123',
        ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['reset_token']);
    }
}