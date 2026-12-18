<?php

namespace Tests\Feature;

use App\Events\NotificationReceived;
use App\Filament\Resources\MechanicResource\Pages\ManageMechanics;
use App\Filament\Resources\RiderVerificationResource\Pages\ManageRiderVerifications;
use App\Jobs\SendExpoPushJob;
use App\Models\AppNotification;
use App\Models\Mechanic;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Queue;
use Livewire\Livewire;
use Tests\TestCase;

class FilamentResourceNotificationTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::factory()->create([
            'role' => 'admin',
            'is_active' => true,
            'is_banned' => false,
        ]);

        Filament::setCurrentPanel(Filament::getPanel('admin'));
    }

    public function test_non_admin_cannot_access_filament_admin_panel(): void
    {
        $rider = User::factory()->create([
            'role' => 'rider',
            'is_active' => true,
            'is_banned' => false,
        ]);

        $this->actingAs($rider)
            ->get('/admin/mechanics')
            ->assertForbidden();
    }

    public function test_admin_can_render_mechanic_and_rider_verification_desks(): void
    {
        $this->actingAs($this->admin)
            ->get('/admin/mechanics')
            ->assertOk();

        $this->actingAs($this->admin)
            ->get('/admin/rider-verifications')
            ->assertOk();
    }

    public function test_approving_mechanic_sends_single_kyc_approved_notification(): void
    {
        Event::fake([NotificationReceived::class]);
        Queue::fake();

        $applicant = User::factory()->create(['role' => 'rider']);
        $mechanic = Mechanic::forceCreate([
            'user_id' => $applicant->id,
            'name' => 'Juan Mechanic',
            'shop_name' => 'Juan Moto Repair',
            'address' => 'Cebu City',
            'specialization' => 'Engine & Electrical',
            'contact_number' => '09171234567',
            'diagnostic_fee_base' => 250,
            'is_verified' => false,
            'verification_status' => 'pending',
            'is_available' => false,
        ]);

        $this->actingAs($this->admin);

        Livewire::test(ManageMechanics::class)
            ->callTableAction('approve', $mechanic)
            ->assertHasNoTableActionErrors();

        $mechanic->refresh();
        $this->assertTrue((bool) $mechanic->is_verified);
        $this->assertSame('approved', $mechanic->verification_status);

        // Ensures only ONE notification fired (no duplicate approve + reject)
        $this->assertSame(1, AppNotification::where('user_id', $applicant->id)->count());
        $this->assertDatabaseHas('app_notifications', [
            'user_id' => $applicant->id,
            'category' => 'kyc',
            'type' => 'mechanic_kyc_approved',
        ]);

        Event::assertDispatched(NotificationReceived::class, 1);
        Queue::assertPushed(SendExpoPushJob::class, 1);
    }

    public function test_rejecting_mechanic_sends_single_kyc_rejected_notification(): void
    {
        Event::fake([NotificationReceived::class]);
        Queue::fake();

        $applicant = User::factory()->create(['role' => 'rider']);
        $mechanic = Mechanic::forceCreate([
            'user_id' => $applicant->id,
            'name' => 'Pedro Mechanic',
            'shop_name' => 'Pedro Motors',
            'address' => 'Mandaue City',
            'specialization' => 'General Repair',
            'contact_number' => '09179876543',
            'diagnostic_fee_base' => 200,
            'is_verified' => false,
            'verification_status' => 'pending',
            'is_available' => false,
        ]);

        $this->actingAs($this->admin);

        Livewire::test(ManageMechanics::class)
            ->callTableAction('reject', $mechanic, data: [
                'rejection_reason' => 'Front ID photo is blurry. Please upload a clearer copy.',
            ])
            ->assertHasNoTableActionErrors();

        $mechanic->refresh();
        $this->assertFalse((bool) $mechanic->is_verified);
        $this->assertSame('rejected', $mechanic->verification_status);

        $this->assertSame(1, AppNotification::where('user_id', $applicant->id)->count());
        $this->assertDatabaseHas('app_notifications', [
            'user_id' => $applicant->id,
            'category' => 'kyc',
            'type' => 'mechanic_kyc_rejected',
        ]);
    }

    public function test_editing_mechanic_shop_does_not_fire_kyc_notifications(): void
    {
        Event::fake([NotificationReceived::class]);
        Queue::fake();

        $applicant = User::factory()->create(['role' => 'rider']);
        $mechanic = Mechanic::forceCreate([
            'user_id' => $applicant->id,
            'name' => 'Marco Mechanic',
            'shop_name' => 'Old Shop Name',
            'address' => 'Lapu-Lapu City',
            'specialization' => 'Brakes',
            'contact_number' => '09170001111',
            'diagnostic_fee_base' => 300,
            'is_verified' => true,
            'verification_status' => 'approved',
            'is_available' => true,
        ]);

        $this->actingAs($this->admin);

        Livewire::test(ManageMechanics::class)
            ->callTableAction('edit_shop', $mechanic, data: [
                'shop_name' => 'Updated Shop Name',
                'address' => 'Lapu-Lapu City',
                'diagnostic_fee_base' => 350,
                'contact_number' => '09170001111',
            ])
            ->assertHasNoTableActionErrors();

        $this->assertSame('Updated Shop Name', $mechanic->fresh()->shop_name);
        $this->assertSame(0, AppNotification::where('user_id', $applicant->id)->count());
    }

    public function test_approving_and_rejecting_rider_id_fires_correct_notifications(): void
    {
        Event::fake([NotificationReceived::class]);
        Queue::fake();

        $riderA = User::factory()->create(['role' => 'rider']);
        $riderA->forceFill([
            'rider_verification_status' => 'pending',
            'gov_id_front_path' => 'kyc/front-a.jpg',
        ])->save();

        $riderB = User::factory()->create(['role' => 'rider']);
        $riderB->forceFill([
            'rider_verification_status' => 'pending',
            'gov_id_front_path' => 'kyc/front-b.jpg',
        ])->save();

        $this->actingAs($this->admin);

        Livewire::test(ManageRiderVerifications::class)
            ->callTableAction('approve', $riderA)
            ->assertHasNoTableActionErrors();

        Livewire::test(ManageRiderVerifications::class)
            ->callTableAction('reject', $riderB, data: [
                'rider_rejection_reason' => 'Selfie with ID is too dark to read clearly.',
            ])
            ->assertHasNoTableActionErrors();

        $this->assertSame('approved', $riderA->fresh()->rider_verification_status);
        $this->assertSame(1, AppNotification::where('user_id', $riderA->id)->count());
        $this->assertDatabaseHas('app_notifications', [
            'user_id' => $riderA->id,
            'type' => 'rider_kyc_approved',
        ]);

        $this->assertSame('rejected', $riderB->fresh()->rider_verification_status);
        $this->assertSame(1, AppNotification::where('user_id', $riderB->id)->count());
        $this->assertDatabaseHas('app_notifications', [
            'user_id' => $riderB->id,
            'type' => 'rider_kyc_rejected',
        ]);
    }
}