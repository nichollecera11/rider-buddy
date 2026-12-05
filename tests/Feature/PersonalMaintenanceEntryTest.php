<?php

namespace Tests\Feature;

use App\Models\Brand;
use App\Models\User;
use App\Models\UserMotorcycle;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;
use App\Models\PersonalMaintenanceEntry;

class PersonalMaintenanceEntryTest extends TestCase
{
    use RefreshDatabase;

    public function test_rider_can_create_a_personal_maintenance_entry_for_own_active_motorcycle(): void
    {
        $user = User::factory()->create();

        $brand = Brand::factory()->create();

        $motorcycle = UserMotorcycle::factory()->create([
            'user_id' => $user->id,
            'brand_id' => $brand->id,
        ]);

        $response = $this->actingAs($user, 'sanctum')
            ->postJson('/api/personal-maintenance-entries', [
                'user_motorcycle_id' => $motorcycle->id,
                'service_type' => 'Oil Change',
                'description' => 'Changed engine oil and cleaned the filter.',
                'odometer_reading' => 12500,
                'service_date' => '2026-12-01',
                'cost' => 450.00,
            ]);

        $response->assertCreated()
            ->assertJsonPath('data.user_id', $user->id)
            ->assertJsonPath('data.user_motorcycle_id', $motorcycle->id)
            ->assertJsonPath('data.service_type', 'Oil Change')
            ->assertJsonPath('data.odometer_reading', 12500)
            ->assertJsonMissingPath('data.is_verified')
            ->assertJsonMissingPath('data.mechanic_id')
            ->assertJsonMissingPath('data.consultation_id');

        $this->assertDatabaseHas('personal_maintenance_entries', [
            'user_id' => $user->id,
            'user_motorcycle_id' => $motorcycle->id,
            'service_type' => 'Oil Change',
        ]);
    }

    public function test_rider_cannot_create_a_personal_entry_for_another_users_motorcycle(): void
    {
        $riderA = User::factory()->create();
        $riderB = User::factory()->create();

        $motorcycle = UserMotorcycle::factory()->create([
            'user_id' => $riderB->id,
        ]);

        $response = $this->actingAs($riderA, 'sanctum')
            ->postJson('/api/personal-maintenance-entries', [
                'user_motorcycle_id' => $motorcycle->id,
                'service_type' => 'Oil Change',
                'service_date' => '2026-12-01',
            ]);

        $response->assertNotFound();

        $this->assertDatabaseMissing('personal_maintenance_entries', [
            'user_id' => $riderA->id,
            'user_motorcycle_id' => $motorcycle->id,
        ]);
    }

    public function test_rider_cannot_create_a_personal_entry_for_an_archived_motorcycle(): void
    {
        $user = User::factory()->create();

        $motorcycle = UserMotorcycle::factory()->create([
            'user_id' => $user->id,
        ]);

        $motorcycle->delete();

        $response = $this->actingAs($user, 'sanctum')
            ->postJson('/api/personal-maintenance-entries', [
                'user_motorcycle_id' => $motorcycle->id,
                'service_type' => 'Oil Change',
                'service_date' => '2026-12-01',
            ]);

        $response->assertNotFound();

        $this->assertDatabaseMissing('personal_maintenance_entries', [
            'user_id' => $user->id,
            'user_motorcycle_id' => $motorcycle->id,
        ]);
    }

    public function test_rider_can_create_a_personal_entry_without_optional_odometer_and_cost(): void
    {
        $user = User::factory()->create();

        $motorcycle = UserMotorcycle::factory()->create([
            'user_id' => $user->id,
        ]);

        $response = $this->actingAs($user, 'sanctum')
            ->postJson('/api/personal-maintenance-entries', [
                'user_motorcycle_id' => $motorcycle->id,
                'service_type' => 'Chain Adjustment',
                'description' => 'Adjusted and lubricated the chain.',
                'service_date' => '2026-12-01',
            ]);

        $response->assertCreated()
            ->assertJsonPath('data.service_type', 'Chain Adjustment')
            ->assertJsonPath('data.odometer_reading', null)
            ->assertJsonPath('data.cost', null);

        $this->assertDatabaseHas('personal_maintenance_entries', [
            'user_id' => $user->id,
            'user_motorcycle_id' => $motorcycle->id,
            'service_type' => 'Chain Adjustment',
            'odometer_reading' => null,
            'cost' => null,
        ]);
    }

    public function test_another_user_cannot_view_a_personal_maintenance_entry(): void
    {
        $owner = User::factory()->create();
        $otherUser = User::factory()->create();

        $motorcycle = UserMotorcycle::factory()->create([
            'user_id' => $owner->id,
        ]);

        $entry = new PersonalMaintenanceEntry([
            'service_type' => 'Oil Change',
            'description' => 'Changed engine oil.',
            'service_date' => '2026-12-01',
        ]);

        $entry->user()->associate($owner);
        $entry->motorcycle()->associate($motorcycle);
        $entry->save();

        $response = $this->actingAs($otherUser, 'sanctum')
            ->getJson("/api/personal-maintenance-entries/{$entry->id}");

        $response->assertForbidden();
    }

    public function test_another_user_cannot_update_a_personal_maintenance_entry(): void
    {
        $owner = User::factory()->create();
        $otherUser = User::factory()->create();

        $motorcycle = UserMotorcycle::factory()->create([
            'user_id' => $owner->id,
        ]);

        $entry = new PersonalMaintenanceEntry([
            'service_type' => 'Oil Change',
            'description' => 'Original description.',
            'service_date' => '2026-12-01',
        ]);

        $entry->user()->associate($owner);
        $entry->motorcycle()->associate($motorcycle);
        $entry->save();

        $response = $this->actingAs($otherUser, 'sanctum')
            ->patchJson("/api/personal-maintenance-entries/{$entry->id}", [
                'description' => 'Unauthorized modification.',
            ]);

        $response->assertForbidden();

        $this->assertDatabaseHas('personal_maintenance_entries', [
            'id' => $entry->id,
            'description' => 'Original description.',
        ]);
    }

    public function test_another_user_cannot_delete_a_personal_maintenance_entry(): void
    {
        $owner = User::factory()->create();
        $otherUser = User::factory()->create();

        $motorcycle = UserMotorcycle::factory()->create([
            'user_id' => $owner->id,
        ]);

        $entry = new PersonalMaintenanceEntry([
            'service_type' => 'Oil Change',
            'description' => 'Owner maintenance record.',
            'service_date' => '2026-12-01',
        ]);

        $entry->user()->associate($owner);
        $entry->motorcycle()->associate($motorcycle);
        $entry->save();

        $response = $this->actingAs($otherUser, 'sanctum')
            ->deleteJson("/api/personal-maintenance-entries/{$entry->id}");

        $response->assertForbidden();

        $this->assertDatabaseHas('personal_maintenance_entries', [
            'id' => $entry->id,
            'deleted_at' => null,
        ]);
    }

    public function test_owner_can_update_their_own_personal_maintenance_entry(): void
    {
        $owner = User::factory()->create();

        $motorcycle = UserMotorcycle::factory()->create([
            'user_id' => $owner->id,
        ]);

        $entry = new PersonalMaintenanceEntry([
            'service_type' => 'Oil Change',
            'description' => 'Changed engine oil.',
            'service_date' => '2026-12-01',
        ]);

        $entry->user()->associate($owner);
        $entry->motorcycle()->associate($motorcycle);
        $entry->save();

        $response = $this->actingAs($owner, 'sanctum')
            ->patchJson("/api/personal-maintenance-entries/{$entry->id}", [
                'service_type' => 'Oil and Filter Change',
                'description' => 'Changed engine oil and replaced the filter.',
                'odometer_reading' => 13000,
                'cost' => 650.00,
            ]);

        $response->assertOk()
            ->assertJsonPath('data.service_type', 'Oil and Filter Change')
            ->assertJsonPath('data.odometer_reading', 13000);

        $this->assertDatabaseHas('personal_maintenance_entries', [
            'id' => $entry->id,
            'user_id' => $owner->id,
            'user_motorcycle_id' => $motorcycle->id,
            'service_type' => 'Oil and Filter Change',
            'odometer_reading' => 13000,
        ]);
    }

    public function test_owner_can_soft_delete_their_own_personal_maintenance_entry(): void
    {
        $owner = User::factory()->create();

        $motorcycle = UserMotorcycle::factory()->create([
            'user_id' => $owner->id,
        ]);

        $entry = new PersonalMaintenanceEntry([
            'service_type' => 'Brake Inspection',
            'description' => 'Checked brake pads.',
            'service_date' => '2026-12-01',
        ]);

        $entry->user()->associate($owner);
        $entry->motorcycle()->associate($motorcycle);
        $entry->save();

        $response = $this->actingAs($owner, 'sanctum')
            ->deleteJson("/api/personal-maintenance-entries/{$entry->id}");

        $response->assertOk();

        $this->assertSoftDeleted('personal_maintenance_entries', [
            'id' => $entry->id,
        ]);
    }

    public function test_owner_cannot_change_protected_fields(): void
    {
        $owner = User::factory()->create();
        $anotherUser = User::factory()->create();

        $motorcycle = UserMotorcycle::factory()->create([
            'user_id' => $owner->id,
        ]);

        $anotherMotorcycle = UserMotorcycle::factory()->create([
            'user_id' => $anotherUser->id,
        ]);

        $entry = new PersonalMaintenanceEntry([
            'service_type' => 'Oil Change',
            'description' => 'Original record.',
            'service_date' => '2026-12-01',
        ]);

        $entry->user()->associate($owner);
        $entry->motorcycle()->associate($motorcycle);
        $entry->save();

        $response = $this->actingAs($owner, 'sanctum')
            ->patchJson("/api/personal-maintenance-entries/{$entry->id}", [
                'user_id' => $anotherUser->id,
                'user_motorcycle_id' => $anotherMotorcycle->id,
                'mechanic_id' => 999,
                'consultation_id' => 999,
                'is_verified' => true,
                'verified_at' => '2026-12-01 10:00:00',
            ]);

        $response->assertUnprocessable()
            ->assertJsonValidationErrors([
                'user_id',
                'user_motorcycle_id',
                'mechanic_id',
                'consultation_id',
                'is_verified',
                'verified_at',
            ]);

        $this->assertDatabaseHas('personal_maintenance_entries', [
            'id' => $entry->id,
            'user_id' => $owner->id,
            'user_motorcycle_id' => $motorcycle->id,
            'service_type' => 'Oil Change',
        ]);
    }

    public function test_rider_can_only_list_their_own_personal_maintenance_entries(): void
    {
        $owner = User::factory()->create();
        $otherUser = User::factory()->create();

        $ownerMotorcycle = UserMotorcycle::factory()->create([
            'user_id' => $owner->id,
        ]);

        $otherMotorcycle = UserMotorcycle::factory()->create([
            'user_id' => $otherUser->id,
        ]);

        $ownerEntry = new PersonalMaintenanceEntry([
            'service_type' => 'Oil Change',
            'service_date' => '2026-12-01',
        ]);
        $ownerEntry->user()->associate($owner);
        $ownerEntry->motorcycle()->associate($ownerMotorcycle);
        $ownerEntry->save();

        $otherEntry = new PersonalMaintenanceEntry([
            'service_type' => 'Brake Inspection',
            'service_date' => '2026-12-01',
        ]);
        $otherEntry->user()->associate($otherUser);
        $otherEntry->motorcycle()->associate($otherMotorcycle);
        $otherEntry->save();

        $response = $this->actingAs($owner, 'sanctum')
            ->getJson('/api/personal-maintenance-entries');

        $response->assertOk()
            ->assertJsonPath('count', 1)
            ->assertJsonCount(1, 'data')
            ->assertJsonFragment([
                'service_type' => 'Oil Change',
            ])
            ->assertJsonMissing([
                'service_type' => 'Brake Inspection',
            ]);
    }

    public function test_owner_can_still_view_personal_history_after_motorcycle_is_archived(): void
    {
        $owner = User::factory()->create();

        $motorcycle = UserMotorcycle::factory()->create([
            'user_id' => $owner->id,
        ]);

        $entry = new PersonalMaintenanceEntry([
            'service_type' => 'Oil Change',
            'description' => 'Changed engine oil before archiving.',
            'service_date' => '2026-12-01',
        ]);

        $entry->user()->associate($owner);
        $entry->motorcycle()->associate($motorcycle);
        $entry->save();

        $motorcycle->delete();

        $response = $this->actingAs($owner, 'sanctum')
            ->getJson('/api/personal-maintenance-entries?user_motorcycle_id=' . $motorcycle->id);

        $response->assertOk()
            ->assertJsonPath('count', 1)
            ->assertJsonPath('data.0.id', $entry->id)
            ->assertJsonPath('data.0.motorcycle.id', $motorcycle->id)
            ->assertJsonPath('data.0.service_type', 'Oil Change');
    }

    public function test_unauthenticated_user_cannot_access_personal_maintenance_entries(): void
    {
        $listResponse = $this->getJson('/api/personal-maintenance-entries');

        $listResponse->assertUnauthorized();

        $createResponse = $this->postJson('/api/personal-maintenance-entries', [
            'user_motorcycle_id' => 1,
            'service_type' => 'Oil Change',
            'service_date' => '2026-12-01',
        ]);

        $createResponse->assertUnauthorized();

    }

    public function test_soft_deleted_entry_cannot_be_accessed_through_resource_endpoints(): void
    {
        $owner = User::factory()->create();

        $motorcycle = UserMotorcycle::factory()->create([
            'user_id' => $owner->id,
        ]);

        $entry = new PersonalMaintenanceEntry([
            'service_type' => 'Oil Change',
            'description' => 'Original maintenance record.',
            'service_date' => '2026-12-01',
        ]);

        $entry->user()->associate($owner);
        $entry->motorcycle()->associate($motorcycle);
        $entry->save();

        // Owner soft-deletes the entry.
        $entry->delete();

        // Owner cannot retrieve the deleted entry.
        $this->actingAs($owner, 'sanctum')
            ->getJson("/api/personal-maintenance-entries/{$entry->id}")
            ->assertNotFound();

        // Owner cannot update the deleted entry.
        $this->patchJson("/api/personal-maintenance-entries/{$entry->id}", [
            'description' => 'Attempted modification.',
        ])->assertNotFound();

        // Owner cannot delete the already deleted entry again.
        $this->deleteJson("/api/personal-maintenance-entries/{$entry->id}")
            ->assertNotFound();

        $this->assertSoftDeleted('personal_maintenance_entries', [
            'id' => $entry->id,
        ]);
    }

    public function test_rider_cannot_submit_protected_fields_when_creating_personal_entry(): void
    {
        $owner = User::factory()->create();
        $anotherUser = User::factory()->create();

        $motorcycle = UserMotorcycle::factory()->create([
            'user_id' => $owner->id,
        ]);

        $anotherMotorcycle = UserMotorcycle::factory()->create([
            'user_id' => $anotherUser->id,
        ]);

        $response = $this->actingAs($owner, 'sanctum')
            ->postJson('/api/personal-maintenance-entries', [
                'user_motorcycle_id' => $motorcycle->id,
                'service_type' => 'Oil Change',
                'service_date' => '2026-12-01',

                // Protected fields must be rejected.
                'user_id' => $anotherUser->id,
                'mechanic_id' => 999,
                'consultation_id' => 999,
                'is_verified' => true,
                'verified_at' => '2026-12-01 10:00:00',
            ]);

        $response->assertUnprocessable()
            ->assertJsonValidationErrors([
                'user_id',
                'mechanic_id',
                'consultation_id',
                'is_verified',
                'verified_at',
            ]);

        $this->assertDatabaseMissing('personal_maintenance_entries', [
            'user_id' => $owner->id,
            'user_motorcycle_id' => $motorcycle->id,
            'service_type' => 'Oil Change',
        ]);
    }


}
