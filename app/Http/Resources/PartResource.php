<?php

namespace App\Http\Resources;

use App\Models\Part;
use App\Models\UserMotorcycle;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class PartResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        /** @var UserMotorcycle|null $matchedBike */
        $matchedBike = $request->attributes->get('matched_motorcycle');

        $resolveImageUrl = static function (?string $path): ?string {
            if (!$path) {
                return null;
            }
            if (str_starts_with($path, 'http://') || str_starts_with($path, 'https://')) {
                return $path;
            }

            return asset('storage/' . ltrim($path, '/'));
        };

        $images = $this->relationLoaded('images')
            ? $this->images
                ->sortByDesc('is_primary')
                ->values()
                ->map(fn ($img) => [
                    'id' => $img->id,
                    'url' => $resolveImageUrl((string) $img->path),
                    'is_primary' => (bool) ($img->is_primary ?? false),
                ])->all()
            : [];

        $mainImageUrl = null;
        if (!empty($this->main_image)) {
            $mainImageUrl = $resolveImageUrl((string) $this->main_image);
            $alreadyInList = collect($images)->contains(fn ($img) => $img['url'] === $mainImageUrl);
            if (!$alreadyInList && $mainImageUrl) {
                array_unshift($images, [
                    'id' => 0,
                    'url' => $mainImageUrl,
                    'is_primary' => true,
                ]);
            }
        } elseif (!empty($images)) {
            $primary = collect($images)->firstWhere('is_primary', true) ?? $images[0];
            $mainImageUrl = $primary['url'];
        }

        $isMotorcycle = $this->isMotorcycle();
        $isPersonal = $this->seller ? $this->seller->isPersonalSeller() : false;
        $checkoutSupported = !$isMotorcycle && ($this->seller ? $this->seller->canAcceptFormalOrders() : false);
        $sellerUser = $this->seller?->relationLoaded('user') ? $this->seller->user : null;

        $verifiedGarageBike = null;
        if ($isMotorcycle && $this->relationLoaded('userMotorcycle') && $this->userMotorcycle) {
            $bike = $this->userMotorcycle;
            $approvedLto = $bike->relationLoaded('ltoCompliances')
                ? $bike->ltoCompliances->first()
                : null;

            $verifiedGarageBike = [
                'id' => $bike->id,
                'has_verified_lto' => (bool) $approvedLto,
                'lto_expiry' => $approvedLto?->registration_expiry?->toDateString(),
                'service_logs_count' => (int) ($bike->maintenance_logs_count ?? 0),
                'personal_logs_count' => (int) ($bike->personal_maintenance_entries_count ?? 0),
            ];
        }

        return [
            'id' => $this->id,
            'seller_id' => $this->seller_id,
            'category_id' => $this->category_id,
            'brand_id' => $this->brand_id,
            'listing_type' => $this->listing_type ?? Part::LISTING_TYPE_PART,
            'part_name' => $this->part_name,
            'part_number' => $this->part_number,
            'slug' => $this->slug,
            'type' => $this->type,
            'price' => [
                'raw' => (float) $this->price,
                'formatted' => '₱' . number_format((float) $this->price, 2),
            ],
            'condition' => ucfirst((string) $this->condition),
            'condition_raw' => $this->condition,
            'status' => $this->status,
            'stock' => (int) $this->stock_quantity,
            'in_stock' => $this->status === 'available' && (int) $this->stock_quantity > 0,
            'is_negotiable' => (bool) $this->is_negotiable,
            'is_universal' => (bool) $this->is_universal,
            'is_open_for_swap' => (bool) $this->is_open_for_swap,
            'swap_preferences' => $this->swap_preferences,
            'dimensions' => $this->dimensions,
            'location' => $this->location ?? $this->seller?->address,
            'oem_compatibility' => $this->oem_compatibility,
            'description' => $this->description,
            'main_image' => $mainImageUrl,
            'images' => $images,
            'listing_source' => $isPersonal ? 'rider' : 'partner_shop',
            'checkout_supported' => $checkoutSupported,
            'fits_garage_bike' => $isMotorcycle
                ? null
                : ($matchedBike ? $this->fitsMotorcycle($matchedBike) : null),
            'compatibilities' => $this->relationLoaded('compatibilities')
                ? $this->compatibilities->map(fn ($rule) => [
                    'id' => $rule->id,
                    'brand_id' => $rule->brand_id,
                    'brand_name' => $rule->brand?->name,
                    'model_keyword' => $rule->model_keyword,
                    'engine_capacity_min' => $rule->engine_capacity_min,
                    'engine_capacity_max' => $rule->engine_capacity_max,
                ])->values()->all()
                : [],
            'motorcycle_specs' => $isMotorcycle ? [
                'year_model' => $this->year_model,
                'odometer_km' => $this->odometer_km,
                'engine_cc' => $this->engine_cc,
                'transmission' => $this->transmission,
                'papers_status' => $this->papers_status,
                'user_motorcycle_id' => $this->user_motorcycle_id,
                'verified_garage_bike' => $verifiedGarageBike,
            ] : null,
            'seller_info' => $this->seller ? [
                'id' => $this->seller->id,
                'user_id' => $this->seller->user_id,
                'seller_type' => $this->seller->seller_type,
                'shop_name' => $this->seller->shop_name,
                'location' => $this->seller->address,
                'contact_number' => $this->seller->contact_number,
                'is_verified' => (bool) $this->seller->is_verified,
                'is_official_store' => (bool) $this->seller->is_official_store,
                'is_featured' => (bool) $this->seller->is_featured,
                'has_delivery' => (bool) $this->seller->has_delivery,
                'is_verified_rider' => (bool) ($sellerUser?->isVerifiedRider() ?? false),
                'avatar_url' => $resolveImageUrl($sellerUser?->avatar_path ?? null),
            ] : null,
            'brand' => $this->brand?->name,
            'category' => $this->category?->name ?? ($isMotorcycle ? 'Motorcycles' : null),
            'posted_at' => $this->created_at?->diffForHumans(),
        ];
    }
}