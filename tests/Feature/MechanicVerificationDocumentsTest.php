<?php

namespace Tests\Feature;

use App\Models\Mechanic;
use App\Models\MechanicMedia;
use App\Models\User;
use App\Services\MechanicPhoneOtpService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\WithMechanicKycPayload;
use Tests\TestCase;

class MechanicVerificationDocumentsTest extends TestCase
{
    use RefreshDatabase, WithMechanicKycPayload;

    private function verifyPhoneFor(User $user, string $phone = '09171234567'): string
    {
        $otpService = app(MechanicPhoneOtpService::class);
        $sent = $otpService->send($user->id, $phone);
        $verified = $otpService->verify($user->id, $phone, $sent['otp']);

        return $verified['phone_verification_token'];
    }

    private function validApplyPayload(User $user, array $overrides = []): array
    {
        $phone = $overrides['contact_number'] ?? '09171234567';
        $token = $overrides['phone_verification_token'] ?? $this->verifyPhoneFor($user, $phone);

        return array_merge([
            'name' => 'Juan Dela Cruz',
            'shop_name' => 'Juan Moto Works',
            'address' => 'Divisoria, Cagayan de Oro City',
            'specialization' => 'Engine & Electrical',
            'contact_number' => $phone,
            'phone_verification_token' => $token,
            'years_experience' => 5,
            'diagnostic_fee_base' => 300,
            'latitude' => 8.4542,
            'longitude' => 124.6319,
            'gov_id_type' => 'drivers_license',
            'gov_id_front' => $this->fakePng('id_front.png'),
            'gov_id_back' => $this->fakePng('id_back.png'),
            'selfie_with_id' => $this->fakePng('selfie.png'),
            'mechanic_certificate' => $this->fakePng('tesda.png'),
            'image' => $this->fakePng('profile.png'),
            'shop_photo' => $this->fakePng('shop.png'),
        ], $overrides);
    }

    public function test_rider_can_request_and_verify_phone_otp_for_mechanic_application(): void
    {
        config(['app.debug' => true]);
        $rider = User::factory()->create(['role' => 'rider']);

        $sendResponse = $this->actingAs($rider, 'sanctum')
            ->postJson('/api/mechanic/apply/otp/send', [
                'contact_number' => '+63 917-123-4567',
            ])
            ->assertOk()
            ->assertJsonPath('data.contact_number', '09171234567');

        $otp = $sendResponse->json('data.debug_otp');
        $this->assertMatchesRegularExpression('/^\d{6}$/', (string) $otp);

        $this->actingAs($rider, 'sanctum')
            ->postJson('/api/mechanic/apply/otp/verify', [
                'contact_number' => '09171234567',
                'otp' => '000000',
            ])
            ->assertStatus(422);

        $this->actingAs($rider, 'sanctum')
            ->postJson('/api/mechanic/apply/otp/verify', [
                'contact_number' => '09171234567',
                'otp' => $otp,
            ])
            ->assertOk()
            ->assertJsonStructure([
                'data' => ['contact_number', 'phone_verification_token', 'verified_at'],
            ]);
    }

    public function test_apply_requires_verified_otp_and_mandatory_kyc_documents(): void
    {
        Storage::fake('public');
        Storage::fake('private');

        $rider = User::factory()->create(['role' => 'rider']);

        $this->actingAs($rider, 'sanctum')
            ->post('/api/mechanic/apply', [
                'address' => 'Carmen, Cagayan de Oro',
                'contact_number' => '09171234567',
                'years_experience' => 3,
                'diagnostic_fee_base' => 250,
            ], ['Accept' => 'application/json'])
            ->assertStatus(422)
            ->assertJsonValidationErrors([
                'phone_verification_token',
                'gov_id_type',
                'gov_id_front',
                'gov_id_back',
                'selfie_with_id',
            ]);
    }

    public function test_apply_stores_kyc_docs_on_private_disk_and_public_media_on_public_disk(): void
    {
        Storage::fake('public');
        Storage::fake('private');

        $rider = User::factory()->create(['role' => 'rider']);

        $response = $this->actingAs($rider, 'sanctum')
            ->post('/api/mechanic/apply', $this->validApplyPayload($rider), [
                'Accept' => 'application/json',
            ])
            ->assertCreated()
            ->assertJsonPath('data.verification_status', 'pending')
            ->assertJsonPath('data.gov_id_type', 'drivers_license');

        $mechanic = Mechanic::with('media')->findOrFail($response->json('data.id'));
        $this->assertNotNull($mechanic->phone_verified_at);

        $mediaByCollection = $mechanic->media->keyBy('collection');

        foreach (['gov_id_front', 'gov_id_back', 'selfie_with_id', 'mechanic_certificate'] as $privateCol) {
            $this->assertTrue($mediaByCollection->has($privateCol), "Missing private collection: {$privateCol}");
            Storage::disk('private')->assertExists($mediaByCollection[$privateCol]->file_path);
            Storage::disk('public')->assertMissing($mediaByCollection[$privateCol]->file_path);
        }

        foreach (['profile', 'shop_photo'] as $publicCol) {
            $this->assertTrue($mediaByCollection->has($publicCol), "Missing public collection: {$publicCol}");
            Storage::disk('public')->assertExists($mediaByCollection[$publicCol]->file_path);
            Storage::disk('private')->assertMissing($mediaByCollection[$publicCol]->file_path);
        }
    }

    public function test_public_mechanic_endpoints_never_leak_private_verification_documents(): void
    {
        Storage::fake('public');
        Storage::fake('private');

        $rider = User::factory()->create(['role' => 'rider']);

        $applyResponse = $this->actingAs($rider, 'sanctum')
            ->post('/api/mechanic/apply', $this->validApplyPayload($rider), [
                'Accept' => 'application/json',
            ])
            ->assertCreated();

        $mechanic = Mechanic::findOrFail($applyResponse->json('data.id'));
        $mechanic->update([
            'is_verified' => true,
            'verification_status' => 'approved',
            'is_available' => true,
        ]);

        // Public index
        $indexResponse = $this->getJson('/api/mechanics')->assertOk();
        $indexMedia = collect($indexResponse->json('data.data.0.media'));
        $this->assertTrue($indexMedia->pluck('collection')->every(
            fn($col) => in_array($col, MechanicMedia::PUBLIC_COLLECTIONS, true)
        ));
        $this->assertArrayNotHasKey('gov_id_type', $indexResponse->json('data.data.0'));

        // Public show
        $showResponse = $this->getJson("/api/mechanics/{$mechanic->id}")->assertOk();
        $showMedia = collect($showResponse->json('data.media'));
        $this->assertTrue($showMedia->pluck('collection')->every(
            fn($col) => in_array($col, MechanicMedia::PUBLIC_COLLECTIONS, true)
        ));
        $this->assertArrayNotHasKey('gov_id_type', $showResponse->json('data'));
    }

    public function test_rejected_resubmission_replaces_old_private_doc_and_deletes_orphan_file(): void
    {
        Storage::fake('public');
        Storage::fake('private');

        $rider = User::factory()->create(['role' => 'rider']);
        $admin = User::factory()->create(['role' => 'admin']);

        $applyResponse = $this->actingAs($rider, 'sanctum')
            ->post('/api/mechanic/apply', $this->validApplyPayload($rider), [
                'Accept' => 'application/json',
            ])
            ->assertCreated();

        $mechanic = Mechanic::with('media')->findOrFail($applyResponse->json('data.id'));
        $oldFrontPath = $mechanic->media->firstWhere('collection', 'gov_id_front')->file_path;

        // Admin rejects due to blurry ID
        $this->actingAs($admin, 'sanctum')
            ->patchJson("/api/admin/mechanics/{$mechanic->id}/verify", [
                'status' => 'rejected',
                'rejection_reason' => 'Front ID photo is blurry.',
            ])
            ->assertOk()
            ->assertJsonPath('data.verification_status', 'rejected');

        // Applicant resubmits a clearer front ID via POST + _method=PATCH (multipart)
        $this->actingAs($rider, 'sanctum')
            ->post("/api/mechanics/{$mechanic->id}", [
                '_method' => 'PATCH',
                'gov_id_front' => $this->fakePng('id_front_clear.png'),
            ], ['Accept' => 'application/json'])
            ->assertOk()
            ->assertJsonPath('data.verification_status', 'pending')
            ->assertJsonPath('data.rejection_reason', null);

        $newFrontPath = $mechanic->fresh()->media()->where('collection', 'gov_id_front')->value('file_path');

        $this->assertNotSame($oldFrontPath, $newFrontPath);
        Storage::disk('private')->assertMissing($oldFrontPath);
        Storage::disk('private')->assertExists($newFrontPath);
    }

    public function test_admin_can_list_pending_applications_and_stream_private_docs_while_non_admins_get_403(): void
    {
        Storage::fake('public');
        Storage::fake('private');

        $rider = User::factory()->create(['role' => 'rider']);
        $otherRider = User::factory()->create(['role' => 'rider']);
        $admin = User::factory()->create(['role' => 'admin']);

        $applyResponse = $this->actingAs($rider, 'sanctum')
            ->post('/api/mechanic/apply', $this->validApplyPayload($rider), [
                'Accept' => 'application/json',
            ])
            ->assertCreated();

        $mechanic = Mechanic::with('media')->findOrFail($applyResponse->json('data.id'));
        $govIdMedia = $mechanic->media->firstWhere('collection', 'gov_id_front');

        // Non-admins blocked with 403
        $this->actingAs($rider, 'sanctum')
            ->getJson('/api/admin/mechanics/pending')
            ->assertForbidden();

        $this->actingAs($rider, 'sanctum')
            ->get("/api/admin/mechanics/{$mechanic->id}/documents/{$govIdMedia->id}", ['Accept' => 'application/json'])
            ->assertForbidden();

        $this->actingAs($otherRider, 'sanctum')
            ->get("/api/admin/mechanics/{$mechanic->id}/documents/{$govIdMedia->id}", ['Accept' => 'application/json'])
            ->assertForbidden();

        // Admin sees pending application with media list
        $this->actingAs($admin, 'sanctum')
            ->getJson('/api/admin/mechanics/pending')
            ->assertOk()
            ->assertJsonPath('data.data.0.id', $mechanic->id);

        // Admin can stream the private file
        $this->actingAs($admin, 'sanctum')
            ->get("/api/admin/mechanics/{$mechanic->id}/documents/{$govIdMedia->id}")
            ->assertOk();
    }
    public function test_apply_rejects_low_resolution_and_duplicate_kyc_photos(): void
    {
        Storage::fake('public');
        Storage::fake('private');

        $rider = User::factory()->create(['role' => 'rider']);

        // 1. Low-resolution photo (< 400x300) rejected
        $this->actingAs($rider, 'sanctum')
            ->post('/api/mechanic/apply', $this->validApplyPayload($rider, [
                'gov_id_front' => $this->fakePng('tiny.png', 200, 150),
            ]), ['Accept' => 'application/json'])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['gov_id_front']);

        // 2. Identical SHA-256 photo reused across two slots rejected
        $this->actingAs($rider, 'sanctum')
            ->post('/api/mechanic/apply', $this->validApplyPayload($rider, [
                'gov_id_front' => $this->fakePng('front.png', 600, 400, 'same-photo'),
                'gov_id_back' => $this->fakePng('back.png', 600, 400, 'same-photo'),
            ]), ['Accept' => 'application/json'])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['gov_id_back']);
    }
}