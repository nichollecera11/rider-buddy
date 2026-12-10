<?php

namespace App\Http\Resources;

use App\Models\Seller;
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
            ? $this->images->map(fn ($img) => [
                'id' => $img->id,
                'url' => $resolveImageUrl((string) $img->path),
                'is_primary' => (bool) ($img->is_primary ?? false),
            ])->values()->all()
            : [];

        $mainImageUrl = null;
        if (!empty($this->main_image)) {
            $mainImageUrl = $resolveImageUrl((string) $this->main_image);
        } elseif (!empty($images)) {
            $primary = collect($images)->firstWhere('is_primary', true) ?? $images[0];
            $mainImageUrl = $primary['url'];
        }

        $isPersonal = $this->seller ? $this->seller->isPersonalSeller() : false;
        $checkoutSupported = $this->seller ? $this->seller->canAcceptFormalOrders() : false;
        $sellerUser = $this->seller?->relationLoaded('user') ? $this->seller->user : null;

        return [
            'id' => $this->id,
            'seller_id' => $this->seller_id,
            'category_id' => $this->category_id,
            'brand_id' => $this->brand_id,
            'part_name' => $this->part_name,
            'part_number' => $this->part_number,
            'slug' => $this->slug,
            'type' => $this->type,
            'price' => [
                'raw' => (float) $this->price,
                'formatted' => '₱' . number_format((float) $this->price, 2),
            ],
            'condition' => $this->condition ? ucfirst((string) $this->condition) : 'New',
            'condition_raw' => $this->condition ?? 'new',
            'status' => $this->status,
            'stock' => (int) $this->stock_quantity,
            'in_stock' => (int) $this->stock_quantity > 0 && $this->status === 'available',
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
            'fits_garage_bike' => $matchedBike ? $this->fitsMotorcycle($matchedBike) : null,
            'compatibilities' => $this->whenLoaded('compatibilities', fn () => $this->compatibilities->map(fn ($rule) => [
                'id' => $rule->id,
                'brand_id' => $rule->brand_id,
                'brand_name' => $rule->brand?->name,
                'model_keyword' => $rule->model_keyword,
                'engine_capacity_min' => $rule->engine_capacity_min,
                'engine_capacity_max' => $rule->engine_capacity_max,
            ])->values()->all()),
            'seller_info' => $this->seller ? [
                'id' => $this->seller->id,
                'user_id' => $this->seller->user_id,
                'seller_type' => $this->seller->seller_type ?? Seller::TYPE_PARTNER_SHOP,
                'shop_name' => $this->seller->shop_name ?: ($sellerUser?->name ?? 'Rider Seller'),
                'location' => $this->location ?? $this->seller->address,
                'contact_number' => $this->seller->contact_number,
                'is_verified' => (bool) $this->seller->is_verified,
                'is_official_store' => (bool) $this->seller->is_official_store,
                'is_featured' => $this->seller->isActivelyFeatured(),
                'has_delivery' => (bool) $this->seller->has_delivery,
                'is_verified_rider' => $sellerUser ? $sellerUser->isVerifiedRider() : false,
                'avatar_url' => $sellerUser ? $sellerUser->avatarUrl() : null,
            ] : null,
            'brand' => $this->brand?->name,
            'category' => $this->category?->name,
            'posted_at' => $this->created_at?->diffForHumans(),
        ];
    }
}