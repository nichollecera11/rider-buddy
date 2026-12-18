<?php

namespace Tests\Feature;

use App\Models\Mechanic;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class MechanicModeAccessTest extends TestCase
{
    use RefreshDatabase;

    /**
     * A regular rider without a mechanic profile gets status "none" from /api/me
     * and is blocked from Mechanic Mode routes with MECHANIC_PROFILE_REQUIRED.
     */
    public function test_rider_without_mechanic_profile_cannot_access_mechanic_mode(): void
    {
        $rider = User::factory()->create([
            'is_active' => true,
            'is_banned' => false,
        ]);

        $this->actingAs($rider, 'sanctum')
            ->getJson('/api/me')
            ->assertOk()
            ->assertJsonPath('data.capabilities.has_mechanic_profile', false)
            ->assertJsonPath('data.capabilities.can_use_mechanic_mode', false)
            ->assertJsonPath('data.capabilities.mechanic_verification_status', 'none')
            ->assertJsonPath('data.mechanic_profile', null);

        $this->actingAs($rider, 'sanctum')
            ->getJson('/api/mechanic/consultations')
            ->assertForbidden()
            ->assertJsonPath('error_code', 'MECHANIC_PROFILE_REQUIRED');
    }

    /**
     * A rider with a pending mechanic application cannot toggle into Mechanic Mode yet.
     */
    public function test_pending_mechanic_cannot_access_mechanic_mode(): void
    {
        $user = User::factory()->create([
            'is_active' => true,
            'is_banned' => false,
        ]);

        Mechanic::factory()
            ->unverified()
            ->create([
                'user_id' => $user->id,
                'verification_status' => 'pending',
            ]);

        $this->actingAs($user, 'sanctum')
            ->getJson('/api/me')
            ->assertOk()
            ->assertJsonPath('data.capabilities.has_mechanic_profile', true)
            ->assertJsonPath('data.capabilities.can_use_mechanic_mode', false)
            ->assertJsonPath('data.capabilities.mechanic_verification_status', 'pending');

        $this->actingAs($user, 'sanctum')
            ->getJson('/api/mechanic/consultations')
            ->assertForbidden()
            ->assertJsonPath('error_code', 'MECHANIC_NOT_VERIFIED')
            ->assertJsonPath('verification_status', 'pending');
    }

    /**
     * A rejected mechanic sees their rejection reason on /api/me and remains blocked.
     */
    public function test_rejected_mechanic_cannot_access_mechanic_mode(): void
    {
        $user = User::factory()->create([
            'is_active' => true,
            'is_banned' => false,
        ]);

        Mechanic::factory()
            ->unverified()
            ->create([
                'user_id' => $user->id,
                'verification_status' => 'rejected',
                'rejection_reason' => 'Blurry TESDA certificate.',
            ]);

        $this->actingAs($user, 'sanctum')
            ->getJson('/api/me')
            ->assertOk()
            ->assertJsonPath('data.capabilities.can_use_mechanic_mode', false)
            ->assertJsonPath('data.capabilities.mechanic_verification_status', 'rejected')
            ->assertJsonPath('data.mechanic_profile.rejection_reason', 'Blurry TESDA certificate.');

        $this->actingAs($user, 'sanctum')
            ->getJson('/api/mechanic/consultations')
            ->assertForbidden()
            ->assertJsonPath('error_code', 'MECHANIC_NOT_VERIFIED')
            ->assertJsonPath('verification_status', 'rejected');
    }

    /**
     * An approved and verified mechanic can toggle into Mechanic Mode and hit protected mechanic endpoints.
     */
    public function test_approved_mechanic_can_access_mechanic_mode(): void
    {
        $user = User::factory()->create([
            'is_active' => true,
            'is_banned' => false,
        ]);

        Mechanic::factory()
            ->verified()
            ->available()
            ->create([
                'user_id' => $user->id,
                'verification_status' => 'approved',
            ]);

        $this->actingAs($user, 'sanctum')
            ->getJson('/api/me')
            ->assertOk()
            ->assertJsonPath('data.capabilities.has_mechanic_profile', true)
            ->assertJsonPath('data.capabilities.can_use_mechanic_mode', true)
            ->assertJsonPath('data.capabilities.mechanic_verification_status', 'approved');

        $this->actingAs($user, 'sanctum')
            ->getJson('/api/mechanic/consultations')
            ->assertOk();
    }

    /**
     * A banned verified mechanic is cut off immediately even with an approved profile.
     */
    public function test_banned_verified_mechanic_is_blocked(): void
    {
        $user = User::factory()->create([
            'is_active' => true,
            'is_banned' => true,
        ]);

        Mechanic::factory()
            ->verified()
            ->available()
            ->create([
                'user_id' => $user->id,
                'verification_status' => 'approved',
            ]);

        $this->actingAs($user, 'sanctum')
            ->getJson('/api/mechanic/consultations')
            ->assertForbidden();
    }
}