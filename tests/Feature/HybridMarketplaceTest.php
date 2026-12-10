<?php

namespace Tests\Feature;

use App\Models\Brand;
use App\Models\Category;
use App\Models\Part;
use App\Models\Seller;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class HybridMarketplaceTest extends TestCase
{
    use RefreshDatabase;

    private function seedTaxonomy(): array
    {
        $category = Category::create([
            'name' => 'Exhaust & Pipes',
            'slug' => 'exhaust-pipes',
        ]);

        $brand = Brand::create([
            'name' => 'Honda',
            'slug' => 'honda',
        ]);

        return [$category, $brand];
    }

    private function makeVerifiedRider(array $overrides = []): User
    {
        $user = User::factory()->create(array_merge([
            'role' => 'rider',
            'phone' => '09171234567',
            'address' => 'Carmen, Cagayan de Oro City',
            'is_active' => true,
            'is_banned' => false,
        ], $overrides));

        $user->forceFill([
            'rider_verification_status' => 'approved',
            'rider_verified_at' => now(),
        ])->save();

        return $user->fresh();
    }

    public function test_unverified_rider_cannot_post_marketplace_listing(): void
    {
        [$category, $brand] = $this->seedTaxonomy();

        $rider = User::factory()->create([
            'role' => 'rider',
            'phone' => '09170001111',
            'address' => 'Divisoria, CDO',
        ]);

        $token = $rider->createToken('test')->plainTextToken;

        $this->withToken($token)->postJson('/api/parts', [
            'category_id' => $category->id,
            'brand_id' => $brand->id,
            'part_name' => 'Used Stock Pipe',
            'type' => 'original',
            'condition' => 'used',
            'price' => 1200,
        ])
            ->assertStatus(403)
            ->assertJsonPath('error_code', 'RIDER_VERIFICATION_REQUIRED');
    }

    public function test_verified_rider_auto_provisions_personal_seller_and_uploads_images(): void
    {
        Storage::fake('public');
        [$category, $brand] = $this->seedTaxonomy();

        $rider = $this->makeVerifiedRider();
        $token = $rider->createToken('test')->plainTextToken;

        $pngBytes = base64_decode(
            'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg=='
        );

        $response = $this->withToken($token)->post('/api/parts', [
            'category_id' => $category->id,
            'brand_id' => $brand->id,
            'part_name' => 'Click 125i Stock Muffler (Slightly Used)',
            'type' => 'original',
            'condition' => 'used',
            'price' => 1850,
            'is_negotiable' => true,
            'is_open_for_swap' => true,
            'swap_preferences' => 'Open to swap with half-face helmet + cash',
            'description' => 'Used for 3 months only, zero dents.',
            'images' => [
                UploadedFile::fake()->createWithContent('pipe1.png', $pngBytes),
                UploadedFile::fake()->createWithContent('pipe2.png', $pngBytes),
            ],
        ], ['Accept' => 'application/json']);

        $response->assertCreated()
            ->assertJsonPath('data.listing_source', 'rider')
            ->assertJsonPath('data.checkout_supported', false)
            ->assertJsonPath('data.is_open_for_swap', true)
            ->assertJsonPath('data.seller_info.seller_type', Seller::TYPE_PERSONAL);

        $this->assertCount(2, $response->json('data.images'));
        $this->assertTrue($response->json('data.images.0.is_primary'));

        $seller = Seller::where('user_id', $rider->id)->first();
        $this->assertNotNull($seller);
        $this->assertSame(Seller::TYPE_PERSONAL, $seller->seller_type);
        $this->assertFalse($seller->is_official_store);
    }

    public function test_casual_rider_is_capped_at_five_active_listings_and_can_repost_after_marking_sold(): void
    {
        [$category, $brand] = $this->seedTaxonomy();
        $rider = $this->makeVerifiedRider();
        $token = $rider->createToken('test')->plainTextToken;

        $firstPartId = null;

        for ($i = 1; $i <= 5; $i++) {
            $res = $this->withToken($token)->postJson('/api/parts', [
                'category_id' => $category->id,
                'brand_id' => $brand->id,
                'part_name' => "Rider Item #{$i}",
                'type' => 'aftermarket',
                'condition' => 'used',
                'price' => 500 + ($i * 100),
            ])->assertCreated();

            if ($i === 1) {
                $firstPartId = $res->json('data.id');
            }
        }

        // 6th active listing must be blocked
        $this->withToken($token)->postJson('/api/parts', [
            'category_id' => $category->id,
            'brand_id' => $brand->id,
            'part_name' => 'Rider Item #6',
            'type' => 'aftermarket',
            'condition' => 'used',
            'price' => 999,
        ])
            ->assertStatus(422)
            ->assertJsonPath('error_code', 'LISTING_LIMIT_REACHED');

        // Mark #1 as sold -> frees up a slot
        $this->withToken($token)->patchJson("/api/parts/{$firstPartId}/status", [
            'status' => 'sold',
        ])->assertOk()->assertJsonPath('data.status', 'sold');

        // Now posting a new listing succeeds
        $this->withToken($token)->postJson('/api/parts', [
            'category_id' => $category->id,
            'brand_id' => $brand->id,
            'part_name' => 'Rider Item #6 After Sale',
            'type' => 'aftermarket',
            'condition' => 'used',
            'price' => 999,
        ])->assertCreated();
    }

    public function test_ghost_order_on_personal_rider_listing_is_blocked(): void
    {
        [$category, $brand] = $this->seedTaxonomy();
        $sellerRider = $this->makeVerifiedRider();
        $buyerRider = $this->makeVerifiedRider(['email' => 'buyer@example.com']);

        $sellerToken = $sellerRider->createToken('seller')->plainTextToken;
        $partId = $this->withToken($sellerToken)->postJson('/api/parts', [
            'category_id' => $category->id,
            'brand_id' => $brand->id,
            'part_name' => 'Used Side Mirrors',
            'type' => 'original',
            'condition' => 'used',
            'price' => 350,
        ])->assertCreated()->json('data.id');

        $buyerToken = $buyerRider->createToken('buyer')->plainTextToken;
        $this->app['auth']->forgetGuards();

        $this->withToken($buyerToken)->postJson('/api/part-orders', [
            'fulfillment_type' => 'pickup',
            'items' => [
                ['part_id' => $partId, 'quantity' => 1],
            ],
        ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['items']);
    }

    public function test_personal_seller_can_upgrade_to_partner_shop_without_403(): void
    {
        [$category, $brand] = $this->seedTaxonomy();
        $rider = $this->makeVerifiedRider();
        $token = $rider->createToken('rider')->plainTextToken;

        // 1. Post casual listing (auto-creates personal seller)
        $this->withToken($token)->postJson('/api/parts', [
            'category_id' => $category->id,
            'brand_id' => $brand->id,
            'part_name' => 'Spare Brake Lever',
            'type' => 'replacement',
            'condition' => 'used',
            'price' => 250,
        ])->assertCreated();

        // 2. Upgrade to Partner Motor Shop via POST /api/sellers
        $upgrade = $this->withToken($token)->postJson('/api/sellers', [
            'shop_name' => 'Kagayan Moto Parts Hub',
            'address' => 'Velez St, Cagayan de Oro City',
            'contact_number' => '09178889999',
            'business_permit_no' => 'CDO-BP-2026-9912',
            'description' => 'Official scooter parts and tires.',
            'has_delivery' => true,
            'is_24_7' => false,
        ]);

        $upgrade->assertOk()
            ->assertJsonPath('upgraded', true)
            ->assertJsonPath('data.seller_type', Seller::TYPE_PARTNER_SHOP)
            ->assertJsonPath('data.verification_status', Seller::VERIFICATION_PENDING);

        // 3. Re-submitting while already pending returns 403
        $this->withToken($token)->postJson('/api/sellers', [
            'shop_name' => 'Duplicate Submit',
            'address' => 'Velez St, CDO',
            'contact_number' => '09178889999',
        ])->assertStatus(403);
    }

    public function test_parts_index_filters_by_listing_source_official_vs_rider(): void
    {
        [$category, $brand] = $this->seedTaxonomy();

        $shopOwner = User::factory()->create(['role' => 'seller']);
        $partnerShop = Seller::create([
            'user_id' => $shopOwner->id,
            'seller_type' => Seller::TYPE_PARTNER_SHOP,
            'shop_name' => 'Divisoria Moto Supply',
            'address' => 'Divisoria, CDO',
            'contact_number' => '09175551234',
        ]);
        $partnerShop->forceFill(['is_verified' => true, 'is_official_store' => true, 'verification_status' => 'approved'])->save();

        $shopPart = Part::create([
            'seller_id' => $partnerShop->id,
            'category_id' => $category->id,
            'brand_id' => $brand->id,
            'part_name' => 'Brand New Motul Oil',
            'type' => 'original',
            'condition' => 'new',
            'price' => 450,
            'is_negotiable' => false,
            'stock_quantity' => 10,
            'is_universal' => true,
            'is_open_for_swap' => false,
        ]);

        $rider = $this->makeVerifiedRider();
        $personalSeller = Seller::findOrCreatePersonalForUser($rider);
        $riderPart = Part::create([
            'seller_id' => $personalSeller->id,
            'category_id' => $category->id,
            'brand_id' => $brand->id,
            'part_name' => 'Rider Used Helmet',
            'type' => 'aftermarket',
            'condition' => 'used',
            'price' => 2200,
            'is_negotiable' => true,
            'stock_quantity' => 1,
            'is_universal' => true,
            'is_open_for_swap' => true,
            'swap_preferences' => 'Swap to modular helmet',
        ]);

        $officialIds = collect($this->getJson('/api/parts?listing_source=official')->assertOk()->json('data'))
            ->pluck('id')->all();
        $this->assertContains($shopPart->id, $officialIds);
        $this->assertNotContains($riderPart->id, $officialIds);

        $riderIds = collect($this->getJson('/api/parts?listing_source=rider')->assertOk()->json('data'))
            ->pluck('id')->all();
        $this->assertContains($riderPart->id, $riderIds);
        $this->assertNotContains($shopPart->id, $riderIds);
    }
}