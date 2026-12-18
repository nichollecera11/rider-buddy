<?php

namespace Database\Seeders;

use App\Models\Brand;
use App\Models\Category;
use App\Models\Part;
use App\Models\Seller;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

class MarketplaceSeeder extends Seeder
{
    public function run(): void
    {
        // 1. Brands
        $brandNames = ['Honda', 'Yamaha', 'Suzuki', 'Kawasaki', 'Motul', 'RCB', 'IRC', 'Yuasa', 'NGK', 'Spyder'];
        $brands = [];
        foreach ($brandNames as $name) {
            $brands[$name] = Brand::firstOrCreate(
                ['slug' => Str::slug($name)],
                ['name' => $name]
            );
        }

        // 2. Categories
        $categoryNames = [
            'Oils & Fluids',
            'CVT & Drive',
            'Brakes & Suspension',
            'Tires & Tubes',
            'Battery & Electrical',
            'Rider Gear',
        ];
        $categories = [];
        foreach ($categoryNames as $name) {
            $categories[$name] = Category::firstOrCreate(
                ['slug' => Str::slug($name)],
                ['name' => $name]
            );
        }

        // 3. CDO Partner Shops
        $shopSpecs = [
            'divisoria' => [
                'email' => 'divisoria.motoparts@riderbuddy.ph',
                'owner' => 'Marco Santos',
                'shop_name' => 'Divisoria MotoParts Hub',
                'address' => 'RN Abejuela St, Divisoria, Cagayan de Oro City',
                'contact_number' => '09178214401',
                'business_permit_no' => 'CDO-BP-2026-101',
                'has_delivery' => true,
                'is_24_7' => false,
                'description' => 'Genuine OEM parts, scooter oils, and CVT essentials right in downtown CDO.',
                'latitude' => 8.4772,
                'longitude' => 124.6459,
                'commission_rate' => 5.00,
                'is_featured' => true,
                'is_verified' => true,
                'is_official_store' => true,
            ],
            'lapasan' => [
                'email' => 'lapasan.cvtworks@riderbuddy.ph',
                'owner' => 'Jomar Villanueva',
                'shop_name' => 'Lapasan Speed & CVT Works',
                'address' => 'CM Recto Ave, Lapasan, Cagayan de Oro City',
                'contact_number' => '09178214402',
                'business_permit_no' => 'CDO-BP-2026-102',
                'has_delivery' => true,
                'is_24_7' => false,
                'description' => 'Scooter CVT tuning, RCB brake upgrades, and performance parts near Agora.',
                'latitude' => 8.4857,
                'longitude' => 124.6612,
                'commission_rate' => 6.00,
                'is_featured' => true,
                'is_verified' => true,
                'is_official_store' => false,
            ],
            'carmen' => [
                'email' => 'carmen.ridergear@riderbuddy.ph',
                'owner' => 'Rhea Bautista',
                'shop_name' => 'Carmen Tires & Rider Gear',
                'address' => 'Vamenta Blvd, Carmen, Cagayan de Oro City',
                'contact_number' => '09178214403',
                'business_permit_no' => 'CDO-BP-2026-103',
                'has_delivery' => false,
                'is_24_7' => false,
                'description' => 'Tubeless tires, batteries, helmets, and rain-ready daily commuter gear.',
                'latitude' => 8.4804,
                'longitude' => 124.6368,
                'commission_rate' => 5.00,
                'is_featured' => false,
                'is_verified' => true,
                'is_official_store' => false,
            ],
        ];

        $sellers = [];
        foreach ($shopSpecs as $key => $spec) {
            $user = User::firstOrCreate(
                ['email' => $spec['email']],
                [
                    'name' => $spec['owner'],
                    'password' => Hash::make('Password123!'),
                    'role' => 'seller',
                    'is_active' => true,
                ]
            );

            $seller = Seller::updateOrCreate(
                ['user_id' => $user->id],
                [
                    'shop_name' => $spec['shop_name'],
                    'address' => $spec['address'],
                    'contact_number' => $spec['contact_number'],
                    'business_permit_no' => $spec['business_permit_no'],
                    'has_delivery' => $spec['has_delivery'],
                    'is_24_7' => $spec['is_24_7'],
                    'description' => $spec['description'],
                    'latitude' => $spec['latitude'],
                    'longitude' => $spec['longitude'],
                    'commission_rate' => $spec['commission_rate'],
                    'is_featured' => $spec['is_featured'],
                    'featured_until' => $spec['is_featured'] ? now()->addMonths(3) : null,
                ]
            );

            $seller->forceFill([
                'is_verified' => $spec['is_verified'],
                'is_official_store' => $spec['is_official_store'],
            ])->save();

            $sellers[$key] = $seller;
        }

        // 4. 15 Realistic PH Motorcycle Parts (type must be: original | replacement | aftermarket)
        $partsCatalog = [
            [
                'slug' => 'motul-scooter-power-le-10w30-08l',
                'seller' => 'divisoria',
                'category' => 'Oils & Fluids',
                'brand' => 'Motul',
                'part_name' => 'Motul Scooter Power LE 10W-30 (0.8L)',
                'part_number' => 'MTL-SC-1030',
                'type' => 'aftermarket',
                'price' => 395.00,
                'stock_quantity' => 24,
                'is_universal' => true,
                'oem_compatibility' => 'All 4T automatic scooters (Click, Beat, Mio, NMAX, Aerox)',
                'description' => '100% synthetic JASO MB engine oil formulated for stop-and-go city commuting.',
                'compatibilities' => [],
            ],
            [
                'slug' => 'yamalube-blue-core-10w40-08l',
                'seller' => 'divisoria',
                'category' => 'Oils & Fluids',
                'brand' => 'Yamaha',
                'part_name' => 'Yamalube Blue Core 10W-40 Scooter Oil (0.8L)',
                'part_number' => 'YML-BC-1040',
                'type' => 'original',
                'price' => 310.00,
                'stock_quantity' => 30,
                'is_universal' => false,
                'oem_compatibility' => 'Yamaha Mio i125, Mio Soul, Mio Gravis, NMAX 155, Aerox 155',
                'description' => 'Official Yamaha semi-synthetic scooter engine oil for smooth Blue Core performance.',
                'compatibilities' => [
                    ['brand' => 'Yamaha', 'model_keyword' => 'Mio', 'min' => 115, 'max' => 125],
                    ['brand' => 'Yamaha', 'model_keyword' => 'NMAX', 'min' => 150, 'max' => 160],
                    ['brand' => 'Yamaha', 'model_keyword' => 'Aerox', 'min' => 150, 'max' => 160],
                ],
            ],
            [
                'slug' => 'honda-pro-gear-oil-120ml',
                'seller' => 'divisoria',
                'category' => 'Oils & Fluids',
                'brand' => 'Honda',
                'part_name' => 'Honda Genuine Scooter Gear Oil (120mL)',
                'part_number' => 'HND-GO-120',
                'type' => 'original',
                'price' => 95.00,
                'stock_quantity' => 40,
                'is_universal' => true,
                'oem_compatibility' => 'Universal scooter final drive gear box',
                'description' => 'Protects final reduction gears against wear during heavy tropical riding.',
                'compatibilities' => [],
            ],
            [
                'slug' => 'honda-click-125i-genuine-v-belt',
                'seller' => 'divisoria',
                'category' => 'CVT & Drive',
                'brand' => 'Honda',
                'part_name' => 'Honda Genuine CVT V-Belt (23100-KZR-601)',
                'part_number' => '23100-KZR-601',
                'type' => 'original',
                'price' => 760.00,
                'stock_quantity' => 14,
                'is_universal' => false,
                'oem_compatibility' => 'Honda Click 125i v1 / v2 / v3 / Click 150i',
                'description' => 'Factory-spec Bando/Honda V-Belt recommended every 18,000–24,000 km.',
                'compatibilities' => [
                    ['brand' => 'Honda', 'model_keyword' => 'Click', 'min' => 125, 'max' => 150],
                ],
            ],
            [
                'slug' => 'yamaha-nmax-aerox-genuine-v-belt',
                'seller' => 'lapasan',
                'category' => 'CVT & Drive',
                'brand' => 'Yamaha',
                'part_name' => 'Yamaha Genuine V-Belt NMAX / Aerox 155',
                'part_number' => '2DP-E7641-00',
                'type' => 'original',
                'price' => 890.00,
                'stock_quantity' => 11,
                'is_universal' => false,
                'oem_compatibility' => 'Yamaha NMAX 155 v1/v2, Aerox 155 v1/v2',
                'description' => 'OEM reinforced drive belt engineered for 155cc VVA torque delivery.',
                'compatibilities' => [
                    ['brand' => 'Yamaha', 'model_keyword' => 'NMAX', 'min' => 150, 'max' => 160],
                    ['brand' => 'Yamaha', 'model_keyword' => 'Aerox', 'min' => 150, 'max' => 160],
                ],
            ],
            [
                'slug' => 'mio-i125-cvt-roller-set-10g',
                'seller' => 'lapasan',
                'category' => 'CVT & Drive',
                'brand' => 'Yamaha',
                'part_name' => 'CVT Flyball Roller Weight Set (10g, 6pcs)',
                'part_number' => 'CVT-FB-M10',
                'type' => 'aftermarket',
                'price' => 340.00,
                'stock_quantity' => 18,
                'is_universal' => false,
                'oem_compatibility' => 'Yamaha Mio i125, Mio Soul i125, Mio Gear',
                'description' => 'Balanced 10g rollers for snappier uphill acceleration on CDO inclines.',
                'compatibilities' => [
                    ['brand' => 'Yamaha', 'model_keyword' => 'Mio', 'min' => 115, 'max' => 125],
                ],
            ],
            [
                'slug' => 'suzuki-raider-150-chain-sprocket-kit',
                'seller' => 'lapasan',
                'category' => 'CVT & Drive',
                'brand' => 'Suzuki',
                'part_name' => 'Heavy-Duty 428H Chain & Sprocket Kit (14T/43T)',
                'part_number' => 'SZK-R150-428',
                'type' => 'replacement',
                'price' => 1150.00,
                'stock_quantity' => 9,
                'is_universal' => false,
                'oem_compatibility' => 'Suzuki Raider R150 Carb / Raider R150 Fi',
                'description' => 'Hardened steel sprocket pair with pre-lubed 428H gold chain.',
                'compatibilities' => [
                    ['brand' => 'Suzuki', 'model_keyword' => 'Raider', 'min' => 150, 'max' => 155],
                ],
            ],
            [
                'slug' => 'rcb-ceramic-front-brake-pads-click-beat',
                'seller' => 'lapasan',
                'category' => 'Brakes & Suspension',
                'brand' => 'RCB',
                'part_name' => 'RCB E-Series Front Brake Pads (Honda Scooter)',
                'part_number' => 'RCB-BP-H01',
                'type' => 'aftermarket',
                'price' => 285.00,
                'stock_quantity' => 22,
                'is_universal' => false,
                'oem_compatibility' => 'Honda Click 125i/150i, Beat Fi, PCX 160 CBS',
                'description' => 'Low-dust ceramic compound with strong wet-weather stopping power.',
                'compatibilities' => [
                    ['brand' => 'Honda', 'model_keyword' => 'Click', 'min' => 125, 'max' => 160],
                    ['brand' => 'Honda', 'model_keyword' => 'Beat', 'min' => 110, 'max' => 115],
                    ['brand' => 'Honda', 'model_keyword' => 'PCX', 'min' => 150, 'max' => 160],
                ],
            ],
            [
                'slug' => 'rcb-front-rear-brake-pads-nmax',
                'seller' => 'lapasan',
                'category' => 'Brakes & Suspension',
                'brand' => 'RCB',
                'part_name' => 'RCB E-Series Brake Pads (Yamaha NMAX / Sniper)',
                'part_number' => 'RCB-BP-Y02',
                'type' => 'aftermarket',
                'price' => 320.00,
                'stock_quantity' => 16,
                'is_universal' => false,
                'oem_compatibility' => 'Yamaha NMAX 155, Sniper 150 / 155',
                'description' => 'Fade-resistant pads engineered for confident downhill braking.',
                'compatibilities' => [
                    ['brand' => 'Yamaha', 'model_keyword' => 'NMAX', 'min' => 150, 'max' => 160],
                    ['brand' => 'Yamaha', 'model_keyword' => 'Sniper', 'min' => 150, 'max' => 155],
                ],
            ],
            [
                'slug' => 'irc-exato-tubeless-tire-90-90-14',
                'seller' => 'carmen',
                'category' => 'Tires & Tubes',
                'brand' => 'IRC',
                'part_name' => 'IRC Exato NR88 Tubeless Tire 90/90-14',
                'part_number' => 'IRC-909014-NR88',
                'type' => 'replacement',
                'price' => 1480.00,
                'stock_quantity' => 12,
                'is_universal' => false,
                'oem_compatibility' => '14-inch scooters (Honda Click, Beat, Yamaha Mio, Aerox)',
                'description' => 'High-grip rain channels built for wet Mindanao highways and city streets.',
                'compatibilities' => [
                    ['brand' => 'Honda', 'model_keyword' => 'Click', 'min' => 125, 'max' => 160],
                    ['brand' => 'Honda', 'model_keyword' => 'Beat', 'min' => 110, 'max' => 115],
                    ['brand' => 'Yamaha', 'model_keyword' => 'Mio', 'min' => 115, 'max' => 125],
                ],
            ],
            [
                'slug' => 'irc-sct-tubeless-tire-130-70-13',
                'seller' => 'carmen',
                'category' => 'Tires & Tubes',
                'brand' => 'IRC',
                'part_name' => 'IRC SCT-007 Rear Tubeless Tire 130/70-13',
                'part_number' => 'IRC-1307013-SCT',
                'type' => 'replacement',
                'price' => 2150.00,
                'stock_quantity' => 8,
                'is_universal' => false,
                'oem_compatibility' => 'Yamaha NMAX 155, Honda ADV 150 / 160, PCX 160',
                'description' => 'Wide-profile rear maxi-scooter tire with reinforced sidewall stability.',
                'compatibilities' => [
                    ['brand' => 'Yamaha', 'model_keyword' => 'NMAX', 'min' => 150, 'max' => 160],
                    ['brand' => 'Honda', 'model_keyword' => 'ADV', 'min' => 150, 'max' => 160],
                    ['brand' => 'Honda', 'model_keyword' => 'PCX', 'min' => 150, 'max' => 160],
                ],
            ],
            [
                'slug' => 'yuasa-ytz6v-mf-battery',
                'seller' => 'carmen',
                'category' => 'Battery & Electrical',
                'brand' => 'Yuasa',
                'part_name' => 'Yuasa YTZ6V Maintenance-Free Battery (12V 5Ah)',
                'part_number' => 'YUA-YTZ6V',
                'type' => 'original',
                'price' => 1350.00,
                'stock_quantity' => 10,
                'is_universal' => false,
                'oem_compatibility' => 'Honda Click 125i/150i/160, PCX, ADV, Suzuki Raider Fi',
                'description' => 'Factory-activated AGM battery with reliable cold-cranking power for ISS scooters.',
                'compatibilities' => [
                    ['brand' => 'Honda', 'model_keyword' => 'Click', 'min' => 125, 'max' => 160],
                    ['brand' => 'Honda', 'model_keyword' => 'PCX', 'min' => 150, 'max' => 160],
                    ['brand' => 'Honda', 'model_keyword' => 'ADV', 'min' => 150, 'max' => 160],
                    ['brand' => 'Suzuki', 'model_keyword' => 'Raider', 'min' => 150, 'max' => 155],
                ],
            ],
            [
                'slug' => 'ngk-iridium-ix-spark-plug-cpr8eaix',
                'seller' => 'divisoria',
                'category' => 'Battery & Electrical',
                'brand' => 'NGK',
                'part_name' => 'NGK Iridium IX Spark Plug (CPR8EAIX-9)',
                'part_number' => 'NGK-CPR8EAIX9',
                'type' => 'aftermarket',
                'price' => 420.00,
                'stock_quantity' => 25,
                'is_universal' => true,
                'oem_compatibility' => 'Honda Click, Beat, ADV, PCX, Yamaha NMAX, Sniper, Mio',
                'description' => 'Fine-wire iridium center electrode for faster starts and cleaner fuel burn.',
                'compatibilities' => [],
            ],
            [
                'slug' => 'spyder-corsa-v2-full-face-helmet',
                'seller' => 'carmen',
                'category' => 'Rider Gear',
                'brand' => 'Spyder',
                'part_name' => 'Spyder Corsa V2 Dual-Visor Full Face Helmet',
                'part_number' => 'SPY-CRSV2-BLK',
                'type' => 'aftermarket',
                'price' => 3495.00,
                'stock_quantity' => 7,
                'is_universal' => true,
                'oem_compatibility' => 'All Riders (ICC & ECE 22.05 Certified)',
                'description' => 'Aerodynamic ABS shell with drop-down sun visor and washable inner padding.',
                'compatibilities' => [],
            ],
            [
                'slug' => 'spyder-weatherproof-rain-suit',
                'seller' => 'carmen',
                'category' => 'Rider Gear',
                'brand' => 'Spyder',
                'part_name' => 'Reflective Heavy-Duty 2-Piece Rider Rain Suit',
                'part_number' => 'SPY-RAIN-2PC',
                'type' => 'aftermarket',
                'price' => 890.00,
                'stock_quantity' => 15,
                'is_universal' => true,
                'oem_compatibility' => 'All Riders (Sizes M / L / XL)',
                'description' => 'Seam-sealed waterproof jacket and pants with high-visibility night stripes.',
                'compatibilities' => [],
            ],
        ];

        foreach ($partsCatalog as $item) {
            $part = Part::updateOrCreate(
                ['slug' => $item['slug']],
                [
                    'seller_id' => $sellers[$item['seller']]->id,
                    'category_id' => $categories[$item['category']]->id,
                    'brand_id' => $brands[$item['brand']]->id,
                    'part_name' => $item['part_name'],
                    'part_number' => $item['part_number'],
                    'type' => $item['type'],
                    'condition' => 'new',
                    'price' => $item['price'],
                    'is_negotiable' => false,
                    'stock_quantity' => $item['stock_quantity'],
                    'oem_compatibility' => $item['oem_compatibility'],
                    'is_universal' => $item['is_universal'],
                    'is_open_for_swap' => false,
                    'description' => $item['description'],
                    'location' => $sellers[$item['seller']]->address,
                    'status' => 'available',
                ]
            );

            $part->compatibilities()->delete();
            foreach ($item['compatibilities'] as $rule) {
                $part->compatibilities()->create([
                    'brand_id' => $brands[$rule['brand']]->id ?? null,
                    'model_keyword' => $rule['model_keyword'],
                    'engine_capacity_min' => $rule['min'] ?? null,
                    'engine_capacity_max' => $rule['max'] ?? null,
                ]);
            }
        }
        $imageColumns = \Illuminate\Support\Facades\Schema::getColumnListing('part_images');
        $pathColumn = collect(['image_path', 'path', 'image_url', 'url', 'image'])
            ->first(fn(string $col) => in_array($col, $imageColumns, true)) ?? 'image_path';

        $categoryThemes = [
            'oils-fluids' => '1E293B/F59E0B',
            'cvt-drive' => '18181B/F97316',
            'brakes-suspension' => '1F2937/EF4444',
            'tires-tubes' => '111827/10B981',
            'battery-electrical' => '0F172A/38BDF8',
            'rider-gear' => '1E1B4B/A855F7',
        ];

        $hasMainImageColumn = \Illuminate\Support\Facades\Schema::hasColumn('parts', 'main_image');
        $imagesTable = (new \App\Models\Image())->getTable();
        $hasIsPrimaryColumn = \Illuminate\Support\Facades\Schema::hasColumn($imagesTable, 'is_primary');

        Part::with(['category', 'brand'])->get()->each(
            function (Part $part) use ($categoryThemes, $hasMainImageColumn, $hasIsPrimaryColumn) {
                $slug = $part->category?->slug ?? 'oils-fluids';
                $colors = $categoryThemes[$slug] ?? '18181B/F97316';
                $brand = $part->brand?->name ? strtoupper($part->brand->name) . "\n" : '';
                $title = Str::limit($part->part_name, 28, '');
                $label = rawurlencode($brand . $title);
                $demoUrl = "https://placehold.co/600x600/{$colors}.png?text={$label}";

                if ($hasMainImageColumn) {
                    $part->update(['main_image' => $demoUrl]);
                }

                $existing = $part->images()->first();
                if ($existing) {
                    $updateData = ['path' => $demoUrl];
                    if ($hasIsPrimaryColumn) {
                        $updateData['is_primary'] = true;
                    }
                    $part->images()->where('id', $existing->id)->update($updateData);
                } else {
                    $image = $part->images()->create([
                        'path' => $demoUrl,
                    ]);
                    if ($hasIsPrimaryColumn) {
                        $part->images()->where('id', $image->id)->update(['is_primary' => true]);
                    }
                }
            }
        );
    }
}