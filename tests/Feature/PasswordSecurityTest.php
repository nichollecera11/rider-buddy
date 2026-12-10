<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class PasswordSecurityTest extends TestCase
{
    use RefreshDatabase;

    public function test_authenticated_user_can_update_password_and_login_with_new_password(): void
    {
        $user = User::factory()->create([
            'password' => Hash::make('OldPass123!'),
        ]);
        $token = $user->createToken('phone-a')->plainTextToken;

        $response = $this->withToken($token)->patchJson('/api/password', [
            'current_password' => 'OldPass123!',
            'password' => 'NewStrongPass456!',
            'password_confirmation' => 'NewStrongPass456!',
        ]);

        $response->assertOk()
            ->assertJsonPath('data.revoked_sessions', 0);

        $this->assertTrue(Hash::check('NewStrongPass456!', $user->fresh()->password));

        $this->postJson('/api/login', [
            'email' => $user->email,
            'password' => 'OldPass123!',
        ])->assertStatus(401);

        $this->postJson('/api/login', [
            'email' => $user->email,
            'password' => 'NewStrongPass456!',
        ])->assertOk();
    }

    public function test_wrong_current_password_returns_422(): void
    {
        $user = User::factory()->create([
            'password' => Hash::make('CorrectPass123!'),
        ]);
        $token = $user->createToken('phone-a')->plainTextToken;

        $this->withToken($token)->patchJson('/api/password', [
            'current_password' => 'WrongPass999!',
            'password' => 'NewStrongPass456!',
            'password_confirmation' => 'NewStrongPass456!',
        ])->assertStatus(422)
            ->assertJsonValidationErrors(['current_password']);
    }

    public function test_new_password_cannot_match_current_password(): void
    {
        $user = User::factory()->create([
            'password' => Hash::make('SamePass123!'),
        ]);
        $token = $user->createToken('phone-a')->plainTextToken;

        $this->withToken($token)->patchJson('/api/password', [
            'current_password' => 'SamePass123!',
            'password' => 'SamePass123!',
            'password_confirmation' => 'SamePass123!',
        ])->assertStatus(422)
            ->assertJsonValidationErrors(['password']);
    }

    public function test_update_password_can_revoke_other_device_tokens_only(): void
    {
        $user = User::factory()->create([
            'password' => Hash::make('OldPass123!'),
        ]);

        $currentToken = $user->createToken('phone-a')->plainTextToken;
        $otherToken = $user->createToken('phone-b')->plainTextToken;

        $this->withToken($currentToken)->patchJson('/api/password', [
            'current_password' => 'OldPass123!',
            'password' => 'NewStrongPass456!',
            'password_confirmation' => 'NewStrongPass456!',
            'logout_other_devices' => true,
        ])->assertOk()
            ->assertJsonPath('data.revoked_sessions', 1);

        $this->app['auth']->forgetGuards();
        $this->withToken($otherToken)->getJson('/api/me')->assertStatus(401);

        $this->app['auth']->forgetGuards();
        $this->withToken($currentToken)->getJson('/api/me')->assertOk();
    }

    public function test_user_can_logout_other_devices_without_changing_password(): void
    {
        $user = User::factory()->create();

        $currentToken = $user->createToken('phone-a')->plainTextToken;
        $otherToken1 = $user->createToken('phone-b')->plainTextToken;
        $otherToken2 = $user->createToken('tablet-c')->plainTextToken;

        $this->withToken($currentToken)
            ->postJson('/api/logout-other-devices')
            ->assertOk()
            ->assertJsonPath('data.revoked_sessions', 2);

        $this->app['auth']->forgetGuards();
        $this->withToken($otherToken1)->getJson('/api/me')->assertStatus(401);

        $this->app['auth']->forgetGuards();
        $this->withToken($otherToken2)->getJson('/api/me')->assertStatus(401);

        $this->app['auth']->forgetGuards();
        $this->withToken($currentToken)->getJson('/api/me')->assertOk();
    }

    public function test_banned_user_cannot_update_password(): void
    {
        $user = User::factory()->create([
            'password' => Hash::make('OldPass123!'),
            'is_banned' => true,
        ]);
        $token = $user->createToken('phone-a')->plainTextToken;

        $this->withToken($token)->patchJson('/api/password', [
            'current_password' => 'OldPass123!',
            'password' => 'NewStrongPass456!',
            'password_confirmation' => 'NewStrongPass456!',
        ])->assertStatus(403);
    }
}