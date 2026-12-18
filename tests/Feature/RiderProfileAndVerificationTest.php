<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class RiderProfileAndVerificationTest extends TestCase
{
    use RefreshDatabase;

    private function fakePng(string $name, int $width, int $height, string $seed = 'default'): UploadedFile
    {
        $chunk = static function (string $type, string $data): string {
            return pack('N', strlen($data)) . $type . $data . pack('N', crc32($type . $data));
        };

        $ihdr = pack('NNCCCCC', $width, $height, 1, 0, 0, 0, 0);
        $rowBytes = (int) ceil($width / 8);
        $raw = str_repeat("\x00" . str_repeat("\x00", $rowBytes), $height);
        $idat = gzcompress($raw, 1);

        $binary = "\x89PNG\r\n\x1a\n"
            . $chunk('IHDR', $ihdr)
            . $chunk('tEXt', "Comment\x00{$seed}")
            . $chunk('IDAT', $idat)
            . $chunk('IEND', '');

        return UploadedFile::fake()->createWithContent($name, $binary);
    }

    public function test_rider_can_update_profile_and_upload_avatar(): void
    {
        Storage::fake('public');

        $rider = User::factory()->create([
            'role' => 'rider',
            'is_active' => true,
            'is_banned' => false,
        ]);

        $token = $rider->createToken('test')->plainTextToken;
        $avatar = $this->fakePng('avatar.png', 300, 300, 'avatar-1');

        $response = $this->withToken($token)->post('/api/profile', [
            'name' => 'Juan Dela Cruz',
            'phone' => '0917-123-4567',
            'address' => 'Brgy. Carmen, Cagayan de Oro City',
            'bio' => 'Weekend rider around Bukidnon loop.',
            'avatar' => $avatar,
            // Attempt mass-assignment privilege escalation — must be ignored
            'rider_verification_status' => 'approved',
        ], ['Accept' => 'application/json']);

        $response->assertOk()
            ->assertJsonPath('data.name', 'Juan Dela Cruz')
            ->assertJsonPath('data.phone', '09171234567')
            ->assertJsonPath('data.capabilities.has_completed_profile', true)
            ->assertJsonPath('data.capabilities.is_verified_rider', false)
            ->assertJsonPath('data.capabilities.rider_verification_status', 'none');

        $rider->refresh();
        $this->assertNotNull($rider->avatar_path);
        Storage::disk('public')->assertExists($rider->avatar_path);
    }

    public function test_invalid_file_upload_for_avatar_returns_422(): void
    {
        Storage::fake('public');

        $rider = User::factory()->create(['role' => 'rider']);
        $token = $rider->createToken('test')->plainTextToken;

        $fakeScript = UploadedFile::fake()->create('malware.txt', 20, 'text/plain');

        $this->withToken($token)->post('/api/profile', [
            'avatar' => $fakeScript,
        ], ['Accept' => 'application/json'])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['avatar']);
    }

    public function test_rider_can_submit_kyc_to_private_disk_and_duplicate_photos_are_rejected(): void
    {
        Storage::fake('private');

        $rider = User::factory()->create([
            'role' => 'rider',
            'phone' => '09178889900',
            'address' => 'Divisoria, Cagayan de Oro City',
        ]);
        $token = $rider->createToken('test')->plainTextToken;

        // 1. Duplicate identical image across slots should fail with 422
        $samePhotoA = $this->fakePng('id-a.png', 600, 450, 'identical-capture');
        $samePhotoB = $this->fakePng('id-b.png', 600, 450, 'identical-capture');
        $this->withToken($token)->post('/api/profile/verify-id', [
            'gov_id_type' => 'drivers_license',
            'gov_id_front' => $samePhotoA,
            'gov_id_back' => $samePhotoB,
            'selfie_with_id' => $this->fakePng('selfie.png', 620, 460, 'selfie-dup-test'),
        ], ['Accept' => 'application/json'])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['gov_id_back']);

        // 2. Three distinct valid captures succeed and store privately
        $front = $this->fakePng('front.png', 600, 450, 'front-real');
        $back = $this->fakePng('back.png', 610, 450, 'back-real');
        $selfie = $this->fakePng('selfie.png', 620, 460, 'selfie-real');

        $response = $this->withToken($token)->post('/api/profile/verify-id', [
            'gov_id_type' => 'drivers_license',
            'gov_id_front' => $front,
            'gov_id_back' => $back,
            'selfie_with_id' => $selfie,
        ], ['Accept' => 'application/json']);

        $response->assertOk()
            ->assertJsonPath('data.capabilities.rider_verification_status', 'pending')
            ->assertJsonPath('data.capabilities.is_verified_rider', false)
            ->assertJsonPath('data.rider_verification.has_submitted_documents', true)
            ->assertJsonMissingPath('data.gov_id_front_path');

        $rider->refresh();
        Storage::disk('private')->assertExists($rider->gov_id_front_path);
        Storage::disk('private')->assertExists($rider->gov_id_back_path);
        Storage::disk('private')->assertExists($rider->gov_id_selfie_path);

        // 3. Re-submitting while pending returns 409
        $this->withToken($token)->post('/api/profile/verify-id', [
            'gov_id_type' => 'drivers_license',
            'gov_id_front' => $this->fakePng('f2.png', 600, 450, 'f2'),
            'gov_id_back' => $this->fakePng('b2.png', 610, 450, 'b2'),
            'selfie_with_id' => $this->fakePng('s2.png', 620, 460, 's2'),
        ], ['Accept' => 'application/json'])->assertStatus(409);
    }

    public function test_approved_rider_unlocks_marketplace_listing_capability(): void
    {
        $rider = User::factory()->create([
            'role' => 'rider',
            'phone' => '09171112233',
            'address' => 'Lapasan, Cagayan de Oro City',
        ]);

        $rider->forceFill([
            'rider_verification_status' => 'approved',
            'rider_verified_at' => now(),
        ])->save();

        $token = $rider->createToken('test')->plainTextToken;

        $this->withToken($token)->getJson('/api/me')
            ->assertOk()
            ->assertJsonPath('data.capabilities.is_verified_rider', true)
            ->assertJsonPath('data.capabilities.can_post_marketplace_listing', true);
    }
}