<?php

namespace Tests\Feature;

use App\Models\Consultation;
use App\Models\DiagnosticReport;
use App\Models\Mechanic;
use App\Models\User;
use App\Models\UserMotorcycle;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DiagnosticReportTest extends TestCase
{
    use RefreshDatabase;

    private function createConsultation(
        User $rider,
        Mechanic $mechanic
    ): Consultation {
        $motorcycle = UserMotorcycle::factory()->create([
            'user_id' => $rider->id,
        ]);

        return Consultation::create([
            'user_id' => $rider->id,
            'mechanic_id' => $mechanic->id,
            'user_motorcycle_id' => $motorcycle->id,
            'consultation_type' => 'sos',
            'issue_description' => 'Engine suddenly stopped.',
            'status' => 'ongoing',
        ]);
    }

    private function createDiagnosticReport(
        Consultation $consultation,
        Mechanic $mechanic
    ): DiagnosticReport {
        return DiagnosticReport::create([
            'consultation_id' => $consultation->id,
            'mechanic_id' => $mechanic->id,
            'findings' => 'The spark plug is worn.',
            'recommended_repairs' => 'Replace the spark plug.',
            'severity' => 'moderate',
            'status' => 'issued',
            'issued_at' => now(),
        ]);
    }

    public function test_rider_can_view_diagnostic_report_for_own_consultation(): void
    {
        $rider = User::factory()->create();
        $mechanic = Mechanic::factory()->verified()->create();
        $consultation = $this->createConsultation($rider, $mechanic);
        $report = $this->createDiagnosticReport($consultation, $mechanic);

        $this->actingAs($rider, 'sanctum')
            ->getJson("/api/diagnostic-reports/{$report->id}")
            ->assertOk();
    }

    public function test_another_rider_cannot_view_diagnostic_report(): void
    {
        $rider = User::factory()->create();
        $anotherRider = User::factory()->create();
        $mechanic = Mechanic::factory()->verified()->create();
        $consultation = $this->createConsultation($rider, $mechanic);
        $report = $this->createDiagnosticReport($consultation, $mechanic);

        $this->actingAs($anotherRider, 'sanctum')
            ->getJson("/api/diagnostic-reports/{$report->id}")
            ->assertForbidden();
    }

    public function test_eligible_mechanic_can_view_own_diagnostic_report(): void
    {
        $rider = User::factory()->create();
        $mechanicUser = User::factory()->create([
            'role' => 'rider',
        ]);
        $mechanic = Mechanic::factory()->verified()->create([
            'user_id' => $mechanicUser->id,
        ]);
        $consultation = $this->createConsultation($rider, $mechanic);
        $report = $this->createDiagnosticReport($consultation, $mechanic);

        $this->actingAs($mechanicUser, 'sanctum')
            ->getJson("/api/diagnostic-reports/{$report->id}")
            ->assertOk();
    }

    public function test_unverified_mechanic_cannot_view_mechanic_side_report(): void
    {
        $rider = User::factory()->create();
        $mechanicUser = User::factory()->create([
            'role' => 'rider',
        ]);
        $mechanic = Mechanic::factory()->unverified()->create([
            'user_id' => $mechanicUser->id,
        ]);
        $consultation = $this->createConsultation($rider, $mechanic);
        $report = $this->createDiagnosticReport($consultation, $mechanic);

        $this->actingAs($mechanicUser, 'sanctum')
            ->getJson("/api/diagnostic-reports/{$report->id}")
            ->assertForbidden();
    }

    public function test_another_mechanic_cannot_view_diagnostic_report(): void
    {
        $rider = User::factory()->create();
        $mechanic = Mechanic::factory()->verified()->create();
        $anotherMechanicUser = User::factory()->create([
            'role' => 'rider',
        ]);
        Mechanic::factory()->verified()->create([
            'user_id' => $anotherMechanicUser->id,
        ]);

        $consultation = $this->createConsultation($rider, $mechanic);
        $report = $this->createDiagnosticReport($consultation, $mechanic);

        $this->actingAs($anotherMechanicUser, 'sanctum')
            ->getJson("/api/diagnostic-reports/{$report->id}")
            ->assertForbidden();
    }

    public function test_rider_role_with_verified_mechanic_profile_can_create_diagnostic_report(): void
    {
        $rider = User::factory()->create();
        $mechanicUser = User::factory()->create([
            'role' => 'rider',
        ]);
        $mechanic = Mechanic::factory()->verified()->create([
            'user_id' => $mechanicUser->id,
        ]);
        $consultation = $this->createConsultation($rider, $mechanic);

        $this->actingAs($mechanicUser, 'sanctum')
            ->postJson(
                "/api/consultations/{$consultation->id}/diagnostic-reports",
                [
                    'findings' => 'The spark plug is worn.',
                    'recommended_repairs' => 'Replace the spark plug.',
                    'severity' => 'moderate',
                    'status' => 'issued',
                ]
            )
            ->assertCreated();

        $this->assertDatabaseHas('diagnostic_reports', [
            'consultation_id' => $consultation->id,
            'mechanic_id' => $mechanic->id,
            'findings' => 'The spark plug is worn.',
        ]);
    }
    public function test_unverified_mechanic_cannot_create_diagnostic_report(): void
    {
        $rider = User::factory()->create();

        $mechanicUser = User::factory()->create([
            'role' => 'rider',
        ]);

        $mechanic = Mechanic::factory()->unverified()->create([
            'user_id' => $mechanicUser->id,
        ]);

        $consultation = $this->createConsultation($rider, $mechanic);

        $this->actingAs($mechanicUser, 'sanctum')
            ->postJson(
                "/api/consultations/{$consultation->id}/diagnostic-reports",
                [
                    'findings' => 'The spark plug is worn.',
                    'recommended_repairs' => 'Replace the spark plug.',
                    'severity' => 'moderate',
                    'status' => 'issued',
                ]
            )
            ->assertForbidden();

        $this->assertDatabaseMissing('diagnostic_reports', [
            'consultation_id' => $consultation->id,
        ]);
    }
    public function test_unverified_mechanic_cannot_update_diagnostic_report(): void
    {
        $rider = User::factory()->create();

        $mechanicUser = User::factory()->create([
            'role' => 'rider',
        ]);

        $mechanic = Mechanic::factory()->unverified()->create([
            'user_id' => $mechanicUser->id,
        ]);

        $consultation = $this->createConsultation($rider, $mechanic);
        $report = $this->createDiagnosticReport($consultation, $mechanic);

        $this->actingAs($mechanicUser, 'sanctum')
            ->patchJson("/api/diagnostic-reports/{$report->id}", [
                'findings' => 'Updated findings from an unverified mechanic.',
            ])
            ->assertForbidden();

        $this->assertDatabaseHas('diagnostic_reports', [
            'id' => $report->id,
            'findings' => 'The spark plug is worn.',
        ]);
    }
    public function test_rider_role_with_verified_mechanic_profile_can_update_diagnostic_report(): void
    {
        $rider = User::factory()->create();

        $mechanicUser = User::factory()->create([
            'role' => 'rider',
        ]);

        $mechanic = Mechanic::factory()->verified()->create([
            'user_id' => $mechanicUser->id,
        ]);

        $consultation = $this->createConsultation($rider, $mechanic);
        $report = DiagnosticReport::create([
            'consultation_id' => $consultation->id,
            'mechanic_id' => $mechanic->id,
            'findings' => 'Initial draft findings.',
            'recommended_repairs' => 'Initial repair recommendation.',
            'severity' => 'moderate',
            'status' => 'draft',
            'issued_at' => null,
        ]);

        $this->actingAs($mechanicUser, 'sanctum')
            ->patchJson("/api/diagnostic-reports/{$report->id}", [
                'findings' => 'Updated findings from an approved mechanic.',
            ])
            ->assertOk();

        $this->assertDatabaseHas('diagnostic_reports', [
            'id' => $report->id,
            'findings' => 'Updated findings from an approved mechanic.',
        ]);
    }
    public function test_inactive_mechanic_cannot_update_diagnostic_report(): void
    {
        $rider = User::factory()->create();

        $mechanicUser = User::factory()->inactive()->create();

        $mechanic = Mechanic::factory()->verified()->create([
            'user_id' => $mechanicUser->id,
        ]);

        $consultation = $this->createConsultation($rider, $mechanic);
        $report = $this->createDiagnosticReport($consultation, $mechanic);

        $this->actingAs($mechanicUser, 'sanctum')
            ->patchJson("/api/diagnostic-reports/{$report->id}", [
                'findings' => 'Updated by an inactive mechanic.',
            ])
            ->assertForbidden();

        $this->assertDatabaseHas('diagnostic_reports', [
            'id' => $report->id,
            'findings' => 'The spark plug is worn.',
        ]);
    }
    public function test_banned_mechanic_cannot_update_diagnostic_report(): void
    {
        $rider = User::factory()->create();

        $mechanicUser = User::factory()->banned()->create();

        $mechanic = Mechanic::factory()->verified()->create([
            'user_id' => $mechanicUser->id,
        ]);

        $consultation = $this->createConsultation($rider, $mechanic);
        $report = $this->createDiagnosticReport($consultation, $mechanic);

        $this->actingAs($mechanicUser, 'sanctum')
            ->patchJson("/api/diagnostic-reports/{$report->id}", [
                'findings' => 'Updated by a banned mechanic.',
            ])
            ->assertForbidden();

        $this->assertDatabaseHas('diagnostic_reports', [
            'id' => $report->id,
            'findings' => 'The spark plug is worn.',
        ]);
    }
    public function test_eligible_assigned_mechanic_can_update_own_draft_report(): void
    {
        $rider = User::factory()->create();

        $mechanicUser = User::factory()->create([
            'role' => 'rider',
        ]);

        $mechanic = Mechanic::factory()->verified()->create([
            'user_id' => $mechanicUser->id,
        ]);

        $consultation = $this->createConsultation($rider, $mechanic);

        $report = DiagnosticReport::create([
            'consultation_id' => $consultation->id,
            'mechanic_id' => $mechanic->id,
            'findings' => 'Initial draft findings.',
            'recommended_repairs' => 'Initial repair recommendation.',
            'severity' => 'moderate',
            'status' => 'draft',
            'issued_at' => null,
        ]);

        $this->actingAs($mechanicUser, 'sanctum')
            ->patchJson("/api/diagnostic-reports/{$report->id}", [
                'findings' => 'Corrected draft findings.',
                'recommended_repairs' => 'Updated repair recommendation.',
            ])
            ->assertOk();

        $this->assertDatabaseHas('diagnostic_reports', [
            'id' => $report->id,
            'findings' => 'Corrected draft findings.',
            'recommended_repairs' => 'Updated repair recommendation.',
            'status' => 'draft',
        ]);
    }
    public function test_mechanic_cannot_update_issued_diagnostic_report(): void
    {
        $rider = User::factory()->create();

        $mechanicUser = User::factory()->create([
            'role' => 'rider',
        ]);

        $mechanic = Mechanic::factory()->verified()->create([
            'user_id' => $mechanicUser->id,
        ]);

        $consultation = $this->createConsultation($rider, $mechanic);
        $report = $this->createDiagnosticReport($consultation, $mechanic);

        $this->actingAs($mechanicUser, 'sanctum')
            ->patchJson("/api/diagnostic-reports/{$report->id}", [
                'findings' => 'Attempted changes after issuance.',
            ])
            ->assertForbidden();

        $this->assertDatabaseHas('diagnostic_reports', [
            'id' => $report->id,
            'findings' => 'The spark plug is worn.',
            'status' => 'issued',
        ]);
    }
    public function test_mechanic_cannot_change_issued_report_back_to_draft(): void
    {
        $rider = User::factory()->create();

        $mechanicUser = User::factory()->create([
            'role' => 'rider',
        ]);

        $mechanic = Mechanic::factory()->verified()->create([
            'user_id' => $mechanicUser->id,
        ]);

        $consultation = $this->createConsultation($rider, $mechanic);
        $report = $this->createDiagnosticReport($consultation, $mechanic);

        $this->actingAs($mechanicUser, 'sanctum')
            ->patchJson("/api/diagnostic-reports/{$report->id}", [
                'status' => 'draft',
            ])
            ->assertForbidden();

        $this->assertDatabaseHas('diagnostic_reports', [
            'id' => $report->id,
            'status' => 'issued',
        ]);
    }
    public function test_mechanic_cannot_delete_diagnostic_report(): void
    {
        $rider = User::factory()->create();

        $mechanicUser = User::factory()->create([
            'role' => 'rider',
        ]);

        $mechanic = Mechanic::factory()->verified()->create([
            'user_id' => $mechanicUser->id,
        ]);

        $consultation = $this->createConsultation($rider, $mechanic);
        $report = $this->createDiagnosticReport($consultation, $mechanic);

        $this->actingAs($mechanicUser, 'sanctum')
            ->deleteJson("/api/diagnostic-reports/{$report->id}")
            ->assertForbidden();

        $this->assertDatabaseHas('diagnostic_reports', [
            'id' => $report->id,
            'deleted_at' => null,
        ]);
    }
    public function test_mechanic_cannot_delete_draft_diagnostic_report(): void
    {
        $rider = User::factory()->create();

        $mechanicUser = User::factory()->create([
            'role' => 'rider',
        ]);

        $mechanic = Mechanic::factory()->verified()->create([
            'user_id' => $mechanicUser->id,
        ]);

        $consultation = $this->createConsultation($rider, $mechanic);

        $report = DiagnosticReport::create([
            'consultation_id' => $consultation->id,
            'mechanic_id' => $mechanic->id,
            'findings' => 'Initial draft findings.',
            'recommended_repairs' => 'Initial repair recommendation.',
            'severity' => 'moderate',
            'status' => 'draft',
            'issued_at' => null,
        ]);

        $this->actingAs($mechanicUser, 'sanctum')
            ->deleteJson("/api/diagnostic-reports/{$report->id}")
            ->assertForbidden();

        $this->assertDatabaseHas('diagnostic_reports', [
            'id' => $report->id,
            'deleted_at' => null,
        ]);
    }
    public function test_admin_can_delete_diagnostic_report(): void
    {
        $rider = User::factory()->create();

        $mechanicUser = User::factory()->create();

        $mechanic = Mechanic::factory()->verified()->create([
            'user_id' => $mechanicUser->id,
        ]);

        $consultation = $this->createConsultation($rider, $mechanic);

        $report = $this->createDiagnosticReport($consultation, $mechanic);

        $admin = User::factory()->admin()->create();

        $this->actingAs($admin, 'sanctum')
            ->deleteJson("/api/diagnostic-reports/{$report->id}")
            ->assertOk();

        $this->assertSoftDeleted('diagnostic_reports', [
            'id' => $report->id,
        ]);
    }
}
