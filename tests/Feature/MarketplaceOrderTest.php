<?php

namespace Tests\Feature;

use App\Models\Brand;
use App\Models\Category;
use App\Models\Part;
use App\Models\PartCompatibility;
use App\Models\PartOrder;
use App\Models\Seller;
use App\Models\User;
use App\Models\UserMotorcycle;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class MarketplaceOrderTest extends TestCase
{
    use RefreshDatabase;

    private function seedCatalog(): array
    {
        $sellerUser = User::factory()->create();
        $seller = Seller::create([
            'user_id' => $sellerUser->id,
            'shop_name' => 'CDO Motoparts Hub',
            'address' => 'Divisoria, Cagayan de Oro City',
            'contact_number' => '09171234567',
            'business_permit_no' => 'BP-CDO-001',
            'has_delivery' => true,
            'is_24_7' => false,
            'commission_rate' => 6.00,
            'is_featured' => true,
        ]);
        $seller->forceFill(['is_verified' => true])->save();

        $honda = Brand::create(['name' => 'Honda', 'slug' => 'honda']);
        $yamaha = Brand::create(['name' => 'Yamaha', 'slug' => 'yamaha']);
        $oilCategory = Category::create(['name' => 'Oils & Fluids', 'slug' => 'oils-fluids']);
        $cvtCategory = Category::create(['name' => 'CVT & Drive', 'slug' => 'cvt-drive']);

        $universalOil = Part::create([
            'seller_id' => $seller->id,
            'category_id' => $oilCategory->id,
            'brand_id' => $honda->id,
            'part_name' => 'Motul Scooter LE 10W-30 0.8L',
            'condition' => 'new',
            'price' => 380.00,
            'stock_quantity' => 10,
            'is_universal' => true,
            'status' => 'available',
        ]);

        $clickBelt = Part::create([
            'seller_id' => $seller->id,
            'category_id' => $cvtCategory->id,
            'brand_id' => $honda->id,
            'part_name' => 'Honda Genuine V-Belt Click 125i',
            'condition' => 'new',
            'price' => 750.00,
            'stock_quantity' => 5,
            'is_universal' => false,
            'oem_compatibility' => 'Honda Click 125i / 150i',
            'status' => 'available',
        ]);

        PartCompatibility::create([
            'part_id' => $clickBelt->id,
            'brand_id' => $honda->id,
            'model_keyword' => 'Click',
            'engine_capacity_min' => 125,
            'engine_capacity_max' => 160,
        ]);

        $nmaxPad = Part::create([
            'seller_id' => $seller->id,
            'category_id' => $cvtCategory->id,
            'brand_id' => $yamaha->id,
            'part_name' => 'RCB Brake Pads Yamaha NMAX',
            'condition' => 'new',
            'price' => 450.00,
            'stock_quantity' => 4,
            'is_universal' => false,
            'oem_compatibility' => 'Yamaha NMAX 155',
            'status' => 'available',
        ]);

        PartCompatibility::create([
            'part_id' => $nmaxPad->id,
            'brand_id' => $yamaha->id,
            'model_keyword' => 'NMAX',
        ]);

        return compact('seller', 'honda', 'yamaha', 'universalOil', 'clickBelt', 'nmaxPad');
    }

    public function test_parts_index_flags_and_filters_parts_matching_rider_garage_bike(): void
    {
        $catalog = $this->seedCatalog();
        $rider = User::factory()->create();
        $token = $rider->createToken('test')->plainTextToken;

        $bike = UserMotorcycle::create([
            'user_id' => $rider->id,
            'brand_id' => $catalog['honda']->id,
            'model' => 'Click 125i v3',
            'engine_capacity' => 125,
            'plate_number' => 'KAC-1234',
            'is_active' => true,
            'is_main' => true,
        ]);

        $filtered = $this->withToken($token)
            ->getJson("/api/parts?motorcycle_id={$bike->id}&only_fits=1")
            ->assertOk();

        $returnedIds = collect($filtered->json('data'))->pluck('id')->all();
        $this->assertContains($catalog['universalOil']->id, $returnedIds);
        $this->assertContains($catalog['clickBelt']->id, $returnedIds);
        $this->assertNotContains($catalog['nmaxPad']->id, $returnedIds);
    }

    public function test_rider_can_place_order_and_stock_and_commission_update_atomically(): void
    {
        $catalog = $this->seedCatalog();
        $rider = User::factory()->create();
        $token = $rider->createToken('test')->plainTextToken;

        $response = $this->withToken($token)->postJson('/api/part-orders', [
            'fulfillment_type' => PartOrder::FULFILLMENT_MECHANIC_INSTALL,
            'notes' => 'Install during PMS',
            'items' => [
                ['part_id' => $catalog['clickBelt']->id, 'quantity' => 2],
            ],
        ]);

        $response->assertCreated()
            ->assertJsonPath('data.status', 'pending')
            ->assertJsonPath('data.fulfillment_type', 'mechanic_install')
            ->assertJsonPath('data.total_amount', 1500)
            ->assertJsonPath('data.platform_commission_amount', 90);

        $this->assertSame(3, $catalog['clickBelt']->fresh()->stock_quantity);
    }

    public function test_ordering_more_than_available_stock_returns_422_and_keeps_stock_intact(): void
    {
        $catalog = $this->seedCatalog();
        $rider = User::factory()->create();
        $token = $rider->createToken('test')->plainTextToken;

        $this->withToken($token)->postJson('/api/part-orders', [
            'fulfillment_type' => PartOrder::FULFILLMENT_PICKUP,
            'items' => [
                ['part_id' => $catalog['clickBelt']->id, 'quantity' => 9],
            ],
        ])->assertStatus(422);

        $this->assertSame(5, $catalog['clickBelt']->fresh()->stock_quantity);
    }

    public function test_cancelling_pending_order_restores_stock(): void
    {
        $catalog = $this->seedCatalog();
        $rider = User::factory()->create();
        $token = $rider->createToken('test')->plainTextToken;

        $created = $this->withToken($token)->postJson('/api/part-orders', [
            'fulfillment_type' => PartOrder::FULFILLMENT_PICKUP,
            'items' => [
                ['part_id' => $catalog['universalOil']->id, 'quantity' => 3],
            ],
        ])->assertCreated();

        $orderId = $created->json('data.id');
        $this->assertSame(7, $catalog['universalOil']->fresh()->stock_quantity);

        $this->withToken($token)
            ->patchJson("/api/part-orders/{$orderId}/cancel", ['reason' => 'Changed mind'])
            ->assertOk()
            ->assertJsonPath('data.status', 'cancelled');

        $this->assertSame(10, $catalog['universalOil']->fresh()->stock_quantity);
    }

    public function test_other_rider_cannot_view_or_cancel_someone_elses_order(): void
    {
        $catalog = $this->seedCatalog();
        $owner = User::factory()->create();
        $stranger = User::factory()->create();

        $orderId = $this->withToken($owner->createToken('owner')->plainTextToken)
            ->postJson('/api/part-orders', [
                'fulfillment_type' => PartOrder::FULFILLMENT_PICKUP,
                'items' => [['part_id' => $catalog['universalOil']->id, 'quantity' => 1]],
            ])->assertCreated()->json('data.id');

        $strangerToken = $stranger->createToken('stranger')->plainTextToken;

        $this->app['auth']->forgetGuards();
        $this->withToken($strangerToken)->getJson("/api/part-orders/{$orderId}")->assertStatus(403);

        $this->app['auth']->forgetGuards();
        $this->withToken($strangerToken)->patchJson("/api/part-orders/{$orderId}/cancel")->assertStatus(403);
    }
}