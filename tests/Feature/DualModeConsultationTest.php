<?php

namespace Tests\Feature;

use App\Models\Consultation;
use App\Models\Mechanic;
use App\Models\User;
use App\Models\UserMotorcycle;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DualModeConsultationTest extends TestCase
{
    use RefreshDatabase;

    public function test_mechanic_in_rider_mode_cannot_book_their_own_mechanic_profile(): void
    {
        $dualUser = User::factory()->create();

        $ownMechanicProfile = Mechanic::factory()
            ->verified()
            ->available()
            ->create(['user_id' => $dualUser->id]);

        $motorcycle = UserMotorcycle::factory()->create([
            'user_id' => $dualUser->id,
        ]);

        $this->actingAs($dualUser, 'sanctum')
            ->postJson('/api/consultations', [
                'mechanic_id' => $ownMechanicProfile->id,
                'user_motorcycle_id' => $motorcycle->id,
                'consultation_type' => 'sos',
                'issue_description' => 'Testing self-booking protection in rider mode.',
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('mechanic_id');

        $this->assertDatabaseCount('consultations', 0);
    }

    public function test_mechanic_in_rider_mode_can_book_another_verified_mechanic(): void
    {
        $dualUser = User::factory()->create();

        Mechanic::factory()
            ->verified()
            ->available()
            ->create(['user_id' => $dualUser->id]);

        $otherMechanic = Mechanic::factory()
            ->verified()
            ->available()
            ->create();

        $motorcycle = UserMotorcycle::factory()->create([
            'user_id' => $dualUser->id,
        ]);

        $this->actingAs($dualUser, 'sanctum')
            ->postJson('/api/consultations', [
                'mechanic_id' => $otherMechanic->id,
                'user_motorcycle_id' => $motorcycle->id,
                'consultation_type' => 'standard',
                'issue_description' => 'Need valve clearance tuning from another shop.',
            ])
            ->assertCreated()
            ->assertJsonPath('data.user_id', $dualUser->id)
            ->assertJsonPath('data.mechanic_id', $otherMechanic->id);
    }

    public function test_mechanic_cannot_modify_cancelled_consultation(): void
    {
        $rider = User::factory()->create();
        $motorcycle = UserMotorcycle::factory()->create(['user_id' => $rider->id]);
        $mechanic = Mechanic::factory()->verified()->available()->create();

        $consultation = Consultation::create([
            'user_id' => $rider->id,
            'mechanic_id' => $mechanic->id,
            'user_motorcycle_id' => $motorcycle->id,
            'consultation_type' => 'sos',
            'issue_description' => 'Flat rear tire on coastal road.',
            'status' => 'cancelled',
        ]);

        $this->actingAs($mechanic->user, 'sanctum')
            ->putJson("/api/consultations/{$consultation->id}", [
                'mechanic_notes' => 'Trying to edit after cancellation.',
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('status');
    }

    public function test_mechanic_job_board_supports_status_filtering(): void
    {
        $rider = User::factory()->create();
        $motorcycle = UserMotorcycle::factory()->create(['user_id' => $rider->id]);
        $mechanic = Mechanic::factory()->verified()->available()->create();

        $pending = Consultation::create([
            'user_id' => $rider->id,
            'mechanic_id' => $mechanic->id,
            'user_motorcycle_id' => $motorcycle->id,
            'consultation_type' => 'sos',
            'issue_description' => 'Engine will not crank at all.',
            'status' => 'pending',
        ]);

        Consultation::create([
            'user_id' => $rider->id,
            'mechanic_id' => $mechanic->id,
            'user_motorcycle_id' => $motorcycle->id,
            'consultation_type' => 'standard',
            'issue_description' => 'Completed oil change service.',
            'status' => 'completed',
        ]);

        $this->actingAs($mechanic->user, 'sanctum')
            ->getJson('/api/mechanic/consultations?status=pending')
            ->assertOk()
            ->assertJsonPath('count', 1)
            ->assertJsonPath('data.0.id', $pending->id);
    }

    public function test_verified_mechanic_dashboard_returns_counts_and_active_job(): void
    {
        $rider = User::factory()->create();
        $motorcycle = UserMotorcycle::factory()->create(['user_id' => $rider->id]);
        $mechanic = Mechanic::factory()->verified()->available()->create([
            'shop_name' => 'Kagay-an Moto Rescue',
        ]);

        Consultation::create([
            'user_id' => $rider->id,
            'mechanic_id' => $mechanic->id,
            'user_motorcycle_id' => $motorcycle->id,
            'consultation_type' => 'sos',
            'issue_description' => 'Battery drained near Divisoria.',
            'status' => 'pending',
        ]);

        $active = Consultation::create([
            'user_id' => $rider->id,
            'mechanic_id' => $mechanic->id,
            'user_motorcycle_id' => $motorcycle->id,
            'consultation_type' => 'sos',
            'issue_description' => 'Broken drive belt on highway.',
            'status' => 'ongoing',
        ]);

        Consultation::create([
            'user_id' => $rider->id,
            'mechanic_id' => $mechanic->id,
            'user_motorcycle_id' => $motorcycle->id,
            'consultation_type' => 'standard',
            'issue_description' => 'Brake pad replacement completed.',
            'status' => 'completed',
        ]);

        $this->actingAs($mechanic->user, 'sanctum')
            ->getJson('/api/mechanic/dashboard')
            ->assertOk()
            ->assertJsonPath('data.mechanic.shop_name', 'Kagay-an Moto Rescue')
            ->assertJsonPath('data.mechanic.is_available', true)
            ->assertJsonPath('data.counts.pending', 1)
            ->assertJsonPath('data.counts.ongoing', 1)
            ->assertJsonPath('data.counts.completed_today', 1)
            ->assertJsonPath('data.counts.total_completed', 1)
            ->assertJsonPath('data.active_consultation.id', $active->id);

        // Regular rider is blocked by verified.mechanic middleware
        $this->actingAs($rider, 'sanctum')
            ->getJson('/api/mechanic/dashboard')
            ->assertForbidden()
            ->assertJsonPath('error_code', 'MECHANIC_PROFILE_REQUIRED');
    }
}