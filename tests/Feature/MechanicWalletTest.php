<?php

namespace Tests\Feature;

use App\Models\Consultation;
use App\Models\Mechanic;
use App\Models\MechanicWallet;
use App\Models\User;
use App\Models\WalletTopupRequest;
use App\Services\MechanicWalletService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\WithMechanicKycPayload;
use Tests\TestCase;

class MechanicWalletTest extends TestCase
{
    use RefreshDatabase, WithMechanicKycPayload;

    public function test_mechanic_with_insufficient_balance_cannot_go_online(): void
    {
        $mechanic = Mechanic::factory()->verified()->create(['is_available' => false]);

        $this->actingAs($mechanic->user, 'sanctum')
            ->patchJson('/api/mechanic/availability', ['is_available' => true])
            ->assertStatus(422)
            ->assertJsonPath('error_code', 'INSUFFICIENT_WALLET_BALANCE');

        // Also blocks implicit toggle (omitting is_available while offline)
        $this->actingAs($mechanic->user, 'sanctum')
            ->patchJson('/api/mechanic/availability', [])
            ->assertStatus(422)
            ->assertJsonPath('error_code', 'INSUFFICIENT_WALLET_BALANCE');
    }

    public function test_frozen_wallet_blocks_going_online_even_with_balance(): void
    {
        $mechanic = Mechanic::factory()->verified()->create(['is_available' => false]);
        MechanicWallet::create([
            'mechanic_id' => $mechanic->id,
            'balance' => 500.00,
            'is_frozen' => true,
        ]);

        $this->actingAs($mechanic->user, 'sanctum')
            ->patchJson('/api/mechanic/availability', ['is_available' => true])
            ->assertStatus(422)
            ->assertJsonPath('error_code', 'INSUFFICIENT_WALLET_BALANCE');
    }

    public function test_mechanic_can_view_wallet_and_submit_gcash_topup_on_private_disk(): void
    {
        Storage::fake('private');
        Storage::fake('public');

        $mechanic = Mechanic::factory()->verified()->create();

        $this->actingAs($mechanic->user, 'sanctum')
            ->getJson('/api/mechanic/wallet')
            ->assertOk()
            ->assertJsonPath('data.wallet.balance', 0)
            ->assertJsonPath('data.wallet.can_go_online', false);

        $response = $this->actingAs($mechanic->user, 'sanctum')
            ->post('/api/mechanic/wallet/topup', [
                'amount' => 300,
                'gcash_reference_no' => 'gcash-ref-998877',
                'receipt_image' => $this->fakePng('receipt.png'),
            ], ['Accept' => 'application/json']);

        $response->assertCreated()
            ->assertJsonPath('data.gcash_reference_no', 'GCASH-REF-998877')
            ->assertJsonPath('data.status', 'pending');

        $topup = WalletTopupRequest::findOrFail($response->json('data.id'));
        Storage::disk('private')->assertExists($topup->receipt_image_path);
        Storage::disk('public')->assertMissing($topup->receipt_image_path);

        // Duplicate GCash reference is rejected
        $this->actingAs($mechanic->user, 'sanctum')
            ->post('/api/mechanic/wallet/topup', [
                'amount' => 300,
                'gcash_reference_no' => 'GCASH-REF-998877',
                'receipt_image' => $this->fakePng('receipt2.png'),
            ], ['Accept' => 'application/json'])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['gcash_reference_no']);
    }

    public function test_admin_topup_approval_credits_wallet_and_writes_audit_log(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $mechanic = Mechanic::factory()->verified()->create();
        $topup = WalletTopupRequest::create([
            'mechanic_id' => $mechanic->id,
            'amount' => 250.00,
            'gcash_reference_no' => 'GCASH-11223344',
            'receipt_image_path' => 'wallet-topups/1/test.png',
            'status' => 'pending',
        ]);

        $service = app(MechanicWalletService::class);
        $tx = $service->approveTopup($topup, $admin->id, 'Verified against GCash statement');

        $this->assertEquals(250.00, (float) $tx->balance_after);
        $this->assertDatabaseHas('mechanic_wallets', [
            'mechanic_id' => $mechanic->id,
            'balance' => 250.00,
            'total_topups' => 250.00,
        ]);
        $this->assertDatabaseHas('wallet_topup_requests', [
            'id' => $topup->id,
            'status' => 'approved',
            'reviewed_by' => $admin->id,
        ]);
        $this->assertDatabaseHas('admin_audit_logs', [
            'action' => 'wallet.topup_approved',
            'target_type' => 'WalletTopupRequest',
            'target_id' => $topup->id,
            'admin_id' => $admin->id,
        ]);
    }

    public function test_starter_bonus_is_idempotent_and_commission_auto_offlines_low_balance(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $mechanic = Mechanic::factory()->verified()->create([
            'is_available' => true,
            'diagnostic_fee_base' => 300.00,
        ]);

        $service = app(MechanicWalletService::class);

        // Starter bonus grants ₱200 once and ignores duplicate calls
        $firstBonus = $service->grantStarterBonusIfEligible($mechanic, $admin->id);
        $secondBonus = $service->grantStarterBonusIfEligible($mechanic, $admin->id);
        $this->assertNotNull($firstBonus);
        $this->assertNull($secondBonus);

        // Set balance to ₱65 so a ₱30 commission drops it to ₱35 (< ₱50 minimum)
        $wallet = $service->getOrCreateWallet($mechanic);
        $wallet->update(['balance' => 65.00]);

        $consultation = Consultation::factory()->create([
            'mechanic_id' => $mechanic->id,
            'agreed_diagnostic_fee' => 300.00,
            'status' => 'completed',
        ]);

        // Deducts 10% (₱30) once and is idempotent on repeat calls
        $firstCharge = $service->deductConsultationCommission($consultation);
        $duplicateCharge = $service->deductConsultationCommission($consultation);

        $this->assertNotNull($firstCharge);
        $this->assertNull($duplicateCharge);
        $this->assertEquals(35.00, (float) $wallet->fresh()->balance);
        $this->assertEquals(30.00, (float) $wallet->fresh()->total_fees_deducted);
        $this->assertFalse((bool) $mechanic->fresh()->is_available);
    }
}