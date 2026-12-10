<?php

namespace Tests\Feature;

use App\Models\Mechanic;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class MechanicModeEligibilityTest extends TestCase
{
    use RefreshDatabase;

    public function test_rider_with_pending_mechanic_profile_cannot_use_mechanic_mode(): void
    {
        $mechanic = Mechanic::factory()->unverified()->create([
            'user_id' => User::factory()->create()->id,
        ]);

        $this->assertFalse($mechanic->user->canUseMechanicMode());
    }

    public function test_rider_with_verified_mechanic_profile_can_use_mechanic_mode(): void
    {
        $mechanic = Mechanic::factory()->verified()->create([
            'user_id' => User::factory()->create()->id,
        ]);

        $this->assertTrue($mechanic->user->canUseMechanicMode());
    }

    public function test_inactive_user_cannot_use_mechanic_mode(): void
    {
        $mechanic = Mechanic::factory()->verified()->create([
            'user_id' => User::factory()->inactive()->create()->id,
        ]);

        $this->assertFalse($mechanic->user->canUseMechanicMode());
    }

    public function test_banned_user_cannot_use_mechanic_mode(): void
    {
        $mechanic = Mechanic::factory()->verified()->create([
            'user_id' => User::factory()->banned()->create()->id,
        ]);

        $this->assertFalse($mechanic->user->canUseMechanicMode());
    }

    public function test_mechanic_availability_does_not_control_mode_access(): void
    {
        $mechanic = Mechanic::factory()
            ->verified()
            ->unavailable()
            ->create([
                'user_id' => User::factory()->create()->id,
            ]);

        $this->assertTrue($mechanic->user->canUseMechanicMode());
    }

    public function test_user_without_mechanic_profile_cannot_use_mechanic_mode(): void
    {
        $user = User::factory()->create();

        $this->assertFalse($user->canUseMechanicMode());
    }
}
