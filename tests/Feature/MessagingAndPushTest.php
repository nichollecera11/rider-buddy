<?php

namespace Tests\Feature;

use App\Events\MessageSent;
use App\Jobs\SendExpoPushJob;
use App\Models\Brand;
use App\Models\Category;
use App\Models\Consultation;
use App\Models\Conversation;
use App\Models\Mechanic;
use App\Models\Part;
use App\Models\Seller;
use App\Models\User;
use App\Models\UserDeviceToken;
use App\Models\UserMotorcycle;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

class MessagingAndPushTest extends TestCase
{
    use RefreshDatabase;

    private function fakePng(string $name = 'symptom.png'): UploadedFile
    {
        $png = base64_decode(
            'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+X2dIAAAAASUVORK5CYII='
        );

        return UploadedFile::fake()->createWithContent($name, $png);
    }

    private function createConsultationFixture(): array
    {
        $rider = User::factory()->create(['role' => 'rider']);
        $mechanicUser = User::factory()->create(['role' => 'rider']);

        $brandName = 'Honda ' . Str::random(4);
        $brand = Brand::forceCreate([
            'name' => $brandName,
            'slug' => Str::slug($brandName),
        ]);
        $bike = UserMotorcycle::create([
            'user_id' => $rider->id,
            'brand_id' => $brand->id,
            'model' => 'Click 125',
            'plate_number' => 'ABC' . rand(100, 999),
            'is_main' => true,
            'is_active' => true,
        ]);

        $mechanic = Mechanic::create([
            'user_id' => $mechanicUser->id,
            'name' => $mechanicUser->name,
            'shop_name' => 'CDO Moto Rescue',
            'address' => 'Carmen, Cagayan de Oro',
            'contact_number' => '09171234567',
            'years_experience' => 5,
            'diagnostic_fee_base' => 250,
            'is_verified' => true,
            'verification_status' => 'approved',
            'is_available' => true,
        ]);

        $consultation = Consultation::create([
            'user_id' => $rider->id,
            'mechanic_id' => $mechanic->id,
            'user_motorcycle_id' => $bike->id,
            'consultation_type' => 'sos',
            'issue_description' => 'Bike stalls at idle near Divisoria',
            'status' => 'accepted',
            'agreed_diagnostic_fee' => 250,
        ]);

        return [$rider, $mechanicUser, $consultation];
    }

    private function createMarketplaceFixture(): array
    {
        $buyer = User::factory()->create(['role' => 'rider']);
        $sellerUser = User::factory()->create(['role' => 'rider']);

        $seller = Seller::create([
            'user_id' => $sellerUser->id,
            'shop_name' => 'Divisoria MotoParts',
            'address' => 'Divisoria, CDO',
            'contact_number' => '09171234567',
            'is_official_store' => true,
            'is_verified' => true,
        ]);

        $brandName = 'Motul ' . Str::random(4);
        $brand = Brand::forceCreate([
            'name' => $brandName,
            'slug' => Str::slug($brandName),
        ]);
        $category = Category::create([
            'name' => 'Oils ' . Str::random(4),
            'slug' => 'oils-' . Str::lower(Str::random(6)),
        ]);

        $part = Part::create([
            'seller_id' => $seller->id,
            'brand_id' => $brand->id,
            'category_id' => $category->id,
            'part_name' => 'Motul Scooter Power 10W-30',
            'slug' => 'motul-scooter-' . Str::lower(Str::random(6)),
            'type' => 'aftermarket',
            'price' => 395,
            'condition' => 'new',
            'status' => 'available',
            'stock' => 10,
        ]);

        return [$buyer, $sellerUser, $seller, $part];
    }

    public function test_consultation_participants_can_open_chat_and_outsiders_are_blocked(): void
    {
        [$rider, $mechanicUser, $consultation] = $this->createConsultationFixture();
        $outsider = User::factory()->create(['role' => 'rider']);

        $res = $this->actingAs($rider, 'sanctum')
            ->postJson("/api/conversations/consultation/{$consultation->id}")
            ->assertCreated()
            ->assertJsonPath('data.type', 'consultation')
            ->assertJsonPath('data.other_participant.id', $mechanicUser->id);

        $conversationId = $res->json('data.id');

        // Mechanic opens the exact same thread (200, not duplicated)
        $this->actingAs($mechanicUser, 'sanctum')
            ->postJson("/api/conversations/consultation/{$consultation->id}")
            ->assertOk()
            ->assertJsonPath('data.id', $conversationId);

        // Outsider cannot open or view
        $this->actingAs($outsider, 'sanctum')
            ->postJson("/api/conversations/consultation/{$consultation->id}")
            ->assertForbidden();

        $this->actingAs($outsider, 'sanctum')
            ->getJson("/api/conversations/{$conversationId}/messages")
            ->assertForbidden();
    }

    public function test_marketplace_chat_opens_and_blocks_self_messaging(): void
    {
        [$buyer, $sellerUser, , $part] = $this->createMarketplaceFixture();

        $this->actingAs($sellerUser, 'sanctum')
            ->postJson('/api/conversations/marketplace', ['part_id' => $part->id])
            ->assertStatus(422);

        $this->actingAs($buyer, 'sanctum')
            ->postJson('/api/conversations/marketplace', ['part_id' => $part->id])
            ->assertCreated()
            ->assertJsonPath('data.type', 'marketplace')
            ->assertJsonPath('data.part_id', $part->id)
            ->assertJsonPath('data.other_participant.id', $sellerUser->id);
    }

    public function test_sending_message_persists_broadcasts_queues_push_and_deduplicates_client_uuid(): void
    {
        Event::fake([MessageSent::class]);
        Queue::fake();

        [$rider, $mechanicUser, $consultation] = $this->createConsultationFixture();
        $convId = $this->actingAs($rider, 'sanctum')
            ->postJson("/api/conversations/consultation/{$consultation->id}")
            ->json('data.id');

        $uuid = (string) Str::uuid();

        $first = $this->actingAs($rider, 'sanctum')
            ->postJson("/api/conversations/{$convId}/messages", [
                'body' => 'Boss, I am near Petron Carmen.',
                'client_uuid' => $uuid,
            ])
            ->assertCreated()
            ->assertJsonPath('data.body', 'Boss, I am near Petron Carmen.')
            ->assertJsonPath('data.client_uuid', $uuid);

        Event::assertDispatched(MessageSent::class, function (MessageSent $event) use ($convId, $mechanicUser) {
            return $event->conversationId === $convId && $event->recipientId === $mechanicUser->id;
        });

        Queue::assertPushed(SendExpoPushJob::class, function (SendExpoPushJob $job) use ($mechanicUser, $convId) {
            return $job->userId === $mechanicUser->id
                && ($job->data['conversation_id'] ?? null) === $convId;
        });

        // Weak-4G retry with same client_uuid returns existing message without duplicating
        $this->actingAs($rider, 'sanctum')
            ->postJson("/api/conversations/{$convId}/messages", [
                'body' => 'Boss, I am near Petron Carmen.',
                'client_uuid' => $uuid,
            ])
            ->assertOk()
            ->assertJsonPath('duplicate', true)
            ->assertJsonPath('data.id', $first->json('data.id'));

        $this->assertDatabaseCount('messages', 1);
    }

    public function test_photo_attachment_stores_on_private_disk_and_streams_only_to_participants(): void
    {
        Storage::fake('private');
        Event::fake([MessageSent::class]);
        Queue::fake();

        [$rider, $mechanicUser, $consultation] = $this->createConsultationFixture();
        $outsider = User::factory()->create(['role' => 'rider']);

        $convId = $this->actingAs($rider, 'sanctum')
            ->postJson("/api/conversations/consultation/{$consultation->id}")
            ->json('data.id');

        $send = $this->actingAs($rider, 'sanctum')
            ->post("/api/conversations/{$convId}/messages", [
                'body' => 'Here is the leaking hose',
                'attachment' => $this->fakePng('hose.png'),
            ], ['Accept' => 'application/json'])
            ->assertCreated()
            ->assertJsonPath('data.has_attachment', true);

        $attachmentUrl = $send->json('data.attachment_url');

        $this->actingAs($mechanicUser, 'sanctum')
            ->get($attachmentUrl)
            ->assertOk();

        $this->actingAs($outsider, 'sanctum')
            ->get($attachmentUrl)
            ->assertForbidden();
    }

    public function test_after_id_sync_read_receipts_and_48h_lock_guard(): void
    {
        Event::fake([MessageSent::class]);
        Queue::fake();

        [$rider, $mechanicUser, $consultation] = $this->createConsultationFixture();
        $convId = $this->actingAs($rider, 'sanctum')
            ->postJson("/api/conversations/consultation/{$consultation->id}")
            ->json('data.id');

        $m1 = $this->actingAs($rider, 'sanctum')
            ->postJson("/api/conversations/{$convId}/messages", ['body' => 'Msg 1'])
            ->json('data.id');
        $m2 = $this->actingAs($rider, 'sanctum')
            ->postJson("/api/conversations/{$convId}/messages", ['body' => 'Msg 2'])
            ->json('data.id');

        // Gap-sync returns only Msg 2
        $this->actingAs($mechanicUser, 'sanctum')
            ->getJson("/api/conversations/{$convId}/messages?after_id={$m1}")
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $m2);

        // Mechanic sees 2 unread, then marks read -> 0 unread
        $this->actingAs($mechanicUser, 'sanctum')
            ->getJson('/api/conversations')
            ->assertOk()
            ->assertJsonPath('meta.unread_total', 2);

        $this->actingAs($mechanicUser, 'sanctum')
            ->postJson("/api/conversations/{$convId}/read")
            ->assertOk()
            ->assertJsonPath('data.updated_count', 2)
            ->assertJsonPath('data.unread_total', 0);

        // Completed over 48h ago locks the thread
        $consultation->timestamps = false;

        $consultation->forceFill([
            'status' => 'completed',
            'updated_at' => now()->subHours(50),
        ])->save();

        $this->actingAs($rider, 'sanctum')
            ->postJson("/api/conversations/{$convId}/messages", ['body' => 'Too late'])
            ->assertStatus(422)
            ->assertJsonPath('code', 'CONVERSATION_LOCKED');
    }

    public function test_device_token_registration_reassignment_and_removal(): void
    {
        $userA = User::factory()->create(['role' => 'rider']);
        $userB = User::factory()->create(['role' => 'rider']);
        $token = 'ExponentPushToken[RiderBuddyTest12345]';

        $this->actingAs($userA, 'sanctum')
            ->postJson('/api/device-tokens', [
                'expo_push_token' => $token,
                'platform' => 'android',
                'device_name' => 'Redmi Note 13',
            ])
            ->assertOk();

        // Another user logs in on the same phone -> token smoothly reassigns
        $this->actingAs($userB, 'sanctum')
            ->postJson('/api/device-tokens', [
                'expo_push_token' => $token,
                'platform' => 'android',
            ])
            ->assertOk();

        $this->assertEquals(
            $userB->id,
            UserDeviceToken::where('expo_push_token', $token)->value('user_id')
        );

        $this->actingAs($userB, 'sanctum')
            ->deleteJson('/api/device-tokens', ['expo_push_token' => $token])
            ->assertOk();

        $this->assertDatabaseMissing('user_device_tokens', ['expo_push_token' => $token]);
    }
}