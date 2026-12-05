<?php

namespace Tests\Feature;

use App\Models\Mechanic;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;
use Tests\Concerns\WithMechanicKycPayload;
use App\Models\MechanicWallet;

class MechanicVerificationAndToggleTest extends TestCase
{
    use RefreshDatabase, WithMechanicKycPayload;

    public function test_rider_can_apply_as_mechanic_and_starts_in_pending_state(): void
    {
        $rider = User::factory()->create();

        $response = $this->actingAs($rider, 'sanctum')
            ->post('/api/mechanic/apply', [
                'shop_name' => 'CDO MotoWorks',
                'address' => 'Carmen, Cagayan de Oro',
                'years_experience' => 4,
                'diagnostic_fee_base' => 250,
                'is_verified' => true,
                'verification_status' => 'approved',
                ...$this->mechanicKycFields($rider),
            ], ['Accept' => 'application/json']);

        $response->assertCreated()
            ->assertJsonPath('data.is_verified', false)
            ->assertJsonPath('data.verification_status', 'pending');

        $this->assertDatabaseHas('mechanics', [
            'user_id' => $rider->id,
            'shop_name' => 'CDO MotoWorks',
            'is_verified' => false,
            'verification_status' => 'pending',
        ]);
    }

    public function test_admin_can_approve_pending_mechanic_and_unlock_mechanic_mode(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $rider = User::factory()->create();

        $mechanic = Mechanic::factory()->unverified()->create([
            'user_id' => $rider->id,
            'verification_status' => 'pending',
        ]);

        // Admin approves
        $this->actingAs($admin, 'sanctum')
            ->patchJson("/api/admin/mechanics/{$mechanic->id}/verify", [
                'status' => 'approved',
            ])
            ->assertOk()
            ->assertJsonPath('data.is_verified', true)
            ->assertJsonPath('data.verification_status', 'approved')
            ->assertJsonPath('data.verified_by', $admin->id);

        // Duplicate approval returns 409 Conflict
        $this->actingAs($admin, 'sanctum')
            ->patchJson("/api/admin/mechanics/{$mechanic->id}/verify", [
                'status' => 'approved',
            ])
            ->assertStatus(409);

        // Rider can now switch into Mechanic Mode via /api/me
        $this->actingAs($rider, 'sanctum')
            ->getJson('/api/me')
            ->assertOk()
            ->assertJsonPath('data.capabilities.can_use_mechanic_mode', true)
            ->assertJsonPath('data.capabilities.mechanic_verification_status', 'approved');
    }

    public function test_admin_rejection_requires_reason_and_resubmission_resets_to_pending(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $rider = User::factory()->create();

        $mechanic = Mechanic::factory()->unverified()->create([
            'user_id' => $rider->id,
            'verification_status' => 'pending',
        ]);

        // Rejecting without reason returns 422
        $this->actingAs($admin, 'sanctum')
            ->patchJson("/api/admin/mechanics/{$mechanic->id}/verify", [
                'status' => 'rejected',
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('rejection_reason');

        // Rejecting with reason succeeds
        $this->actingAs($admin, 'sanctum')
            ->patchJson("/api/admin/mechanics/{$mechanic->id}/verify", [
                'status' => 'rejected',
                'rejection_reason' => 'Incomplete shop address and blurry ID.',
            ])
            ->assertOk()
            ->assertJsonPath('data.is_verified', false)
            ->assertJsonPath('data.verification_status', 'rejected');

        // Mechanic edits profile to fix details -> resets back to pending
        $this->actingAs($rider, 'sanctum')
            ->patchJson("/api/mechanics/{$mechanic->id}", [
                'address' => 'Divisoria, Cagayan de Oro City',
            ])
            ->assertOk()
            ->assertJsonPath('data.verification_status', 'pending')
            ->assertJsonPath('data.rejection_reason', null);
    }

    public function test_verified_mechanic_can_toggle_availability_and_update_gps(): void
    {
        $user = User::factory()->create();
        $mechanic = Mechanic::factory()->verified()->available()->create([
            'user_id' => $user->id,
            'verification_status' => 'approved',
        ]);

        // Go offline
        $this->actingAs($user, 'sanctum')
            ->patchJson('/api/mechanic/availability', [
                'is_available' => false,
            ])
            ->assertOk()
            ->assertJsonPath('data.is_available', false);
        MechanicWallet::create([
            'mechanic_id' => $mechanic->id,
            'balance' => 200.00,
        ]);

        // Go back online with fresh GPS coordinates
        $this->actingAs($user, 'sanctum')
            ->patchJson('/api/mechanic/availability', [
                'is_available' => true,
                'latitude' => 8.4822,
                'longitude' => 124.6472,
            ])
            ->assertOk()
            ->assertJsonPath('data.is_available', true);

        $this->assertDatabaseHas('mechanics', [
            'id' => $mechanic->id,
            'is_available' => true,
            'latitude' => 8.4822,
            'longitude' => 124.6472,
        ]);
    }
}