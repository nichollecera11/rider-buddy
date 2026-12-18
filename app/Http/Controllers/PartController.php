<?php

namespace App\Http\Controllers;

use App\Http\Requests\PartRequest;
use App\Http\Resources\PartResource;
use App\Models\Part;
use App\Models\Seller;
use App\Models\UserMotorcycle;
use Exception;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;

class PartController extends Controller
{
    public function index(Request $request)
    {
        $matchedBike = null;
        $authUser = $request->user('sanctum');

        if ($request->filled('motorcycle_id') && $authUser) {
            $matchedBike = UserMotorcycle::with('brand')
                ->where('id', $request->integer('motorcycle_id'))
                ->where('user_id', $authUser->id)
                ->first();

            if ($matchedBike) {
                $request->attributes->set('matched_motorcycle', $matchedBike);
            }
        }

        $query = Part::with($this->listingRelations());

        // Hide sold items from the public storefront unless explicitly requested
        if (!$request->boolean('include_sold') && !$request->filled('status')) {
            $query->where('parts.status', 'available');
        } elseif ($request->filled('status')) {
            $query->where('parts.status', $request->input('status'));
        }

        // Hybrid storefront filter: all | official | rider
        $listingSource = $request->input('listing_source');
        if ($listingSource === 'official') {
            $query->whereHas('seller', fn ($s) => $s->where('seller_type', Seller::TYPE_PARTNER_SHOP));
        } elseif ($listingSource === 'rider') {
            $query->whereHas('seller', fn ($s) => $s->where('seller_type', Seller::TYPE_PERSONAL));
        }
        // Filter by listing_type: part | motorcycle
        $listingType = $request->input('listing_type');
        if (in_array($listingType, [Part::LISTING_TYPE_PART, Part::LISTING_TYPE_MOTORCYCLE], true)) {
            $query->where('parts.listing_type', $listingType);
        }

        if ($request->boolean('is_open_for_swap')) {
            $query->where('parts.is_open_for_swap', true);
        }

        if ($request->filled('search')) {
            $search = mb_strtolower(trim((string) $request->input('search')));
            $pattern = "%{$search}%";

            $query->where(function ($q) use ($pattern) {
                $q->whereRaw('LOWER(parts.part_name) LIKE ?', [$pattern])
                    ->orWhereRaw('LOWER(COALESCE(parts.part_number, \'\')) LIKE ?', [$pattern])
                    ->orWhereRaw('LOWER(COALESCE(parts.oem_compatibility, \'\')) LIKE ?', [$pattern])
                    ->orWhereRaw('LOWER(COALESCE(parts.description, \'\')) LIKE ?', [$pattern])
                    ->orWhereHas('brand', fn ($b) => $b->whereRaw('LOWER(name) LIKE ?', [$pattern]))
                    ->orWhereHas('category', fn ($c) => $c->whereRaw('LOWER(name) LIKE ?', [$pattern]))
                    ->orWhereHas('seller', fn ($s) => $s->whereRaw('LOWER(COALESCE(shop_name, \'\')) LIKE ?', [$pattern]));
            });
        }

        $query->when($request->seller_id, fn ($q, $sellerId) => $q->where('parts.seller_id', $sellerId));
        $query->when($request->brand_id, fn ($q, $brandId) => $q->where('parts.brand_id', $brandId));
        $query->when($request->category_id, fn ($q, $categoryId) => $q->where('parts.category_id', $categoryId));
        $query->when($request->condition, fn ($q, $cond) => $q->where('parts.condition', $cond));
        $query->when($request->min_price, fn ($q, $min) => $q->where('parts.price', '>=', $min));
        $query->when($request->max_price, fn ($q, $max) => $q->where('parts.price', '<=', $max));

        if ($request->boolean('in_stock')) {
            $query->where('parts.stock_quantity', '>', 0)->where('parts.status', 'available');
        }

        $query->when($request->oem_compatibility, function ($q, $oem) {
            $q->where(function ($subQuery) use ($oem) {
                $subQuery->where('parts.oem_compatibility', 'like', "%{$oem}%")
                    ->orWhere('parts.is_universal', true);
            });
        });

        if ($matchedBike && $request->boolean('only_fits')) {
            $query->where('parts.listing_type', Part::LISTING_TYPE_PART);
            $bikeModel = trim((string) $matchedBike->model);
            $bikeBrandId = $matchedBike->brand_id;
            $bikeBrandName = trim((string) ($matchedBike->brand?->name ?? ''));
            $bikeCc = is_numeric($matchedBike->engine_capacity) ? (int) $matchedBike->engine_capacity : null;

            $query->where(function ($fitQuery) use ($bikeModel, $bikeBrandId, $bikeBrandName, $bikeCc) {
                $fitQuery->where('parts.is_universal', true)
                    ->orWhereHas('compatibilities', function ($comp) use ($bikeModel, $bikeBrandId, $bikeCc) {
                        $comp->where(function ($b) use ($bikeBrandId) {
                            $b->whereNull('brand_id');
                            if ($bikeBrandId) {
                                $b->orWhere('brand_id', $bikeBrandId);
                            }
                        });

                        if ($bikeModel !== '') {
                            $comp->where(function ($m) use ($bikeModel) {
                                $m->whereNull('model_keyword')
                                    ->orWhere('model_keyword', '')
                                    ->orWhereRaw("LOWER(?) LIKE CONCAT('%', LOWER(model_keyword), '%')", [$bikeModel]);
                            });
                        }

                        if (!is_null($bikeCc)) {
                            $comp->where(function ($cc) use ($bikeCc) {
                                $cc->whereNull('engine_capacity_min')
                                    ->orWhere('engine_capacity_min', '<=', $bikeCc);
                            })->where(function ($cc) use ($bikeCc) {
                                $cc->whereNull('engine_capacity_max')
                                    ->orWhere('engine_capacity_max', '>=', $bikeCc);
                            });
                        }
                    });

                if ($bikeModel !== '') {
                    $fitQuery->orWhere('parts.oem_compatibility', 'like', "%{$bikeModel}%");
                } elseif ($bikeBrandName !== '') {
                    $fitQuery->orWhere('parts.oem_compatibility', 'like', "%{$bikeBrandName}%");
                }
            });
        }

        if ($request->boolean('featured_first', true)) {
            $query->leftJoin('sellers', 'parts.seller_id', '=', 'sellers.id')
                ->select('parts.*')
                ->orderByDesc('sellers.is_featured')
                ->orderByDesc('parts.id');
        } else {
            $query->latest('parts.id');
        }

        $parts = $query->paginate(min(max((int) $request->integer('per_page', 12), 1), 50));

        return PartResource::collection($parts);
    }

    /**
     * Authenticated rider/seller's own listings + active quota summary.
     */
    public function myListings(Request $request)
    {
        $user = $request->user();
        $seller = Seller::where('user_id', $user->id)->first();

        if (!$seller) {
            return response()->json([
                'data' => [],
                'meta' => [
                    'seller_type' => 'none',
                    'active_count' => 0,
                    'max_active_listings' => Part::MAX_PERSONAL_ACTIVE_LISTINGS,
                    'is_unlimited' => $user->isAdmin(),
                    'can_post' => $user->isAdmin() || $user->canPostMarketplaceListing(),
                ],
            ], 200);
        }

        $parts = Part::with($this->listingRelations())
            ->where('seller_id', $seller->id)
            ->when($request->filled('status'), fn ($q) => $q->where('status', $request->input('status')))
            ->latest('id')
            ->get();

        $isUnlimited = $user->isAdmin() || $seller->isApprovedPartnerShop();
        $activeCount = $seller->parts()->where('status', 'available')->count();

        return response()->json([
            'data' => PartResource::collection($parts)->resolve($request),
            'meta' => [
                'seller_type' => $seller->seller_type,
                'active_count' => $activeCount,
                'max_active_listings' => $isUnlimited ? null : Part::MAX_PERSONAL_ACTIVE_LISTINGS,
                'is_unlimited' => $isUnlimited,
                'can_post' => $user->isAdmin() || $seller->isApprovedPartnerShop() || $user->canPostMarketplaceListing(),
            ],
        ], 200);
    }

    public function store(PartRequest $request)
    {
        $user = $request->user();
        $existingSeller = Seller::where('user_id', $user->id)->first();

        $canPostAsAdmin = $user->isAdmin();
        $canPostAsApprovedShop = $existingSeller && $existingSeller->isApprovedPartnerShop();
        $canPostAsVerifiedRider = $user->canPostMarketplaceListing();

        if (!$canPostAsAdmin && !$canPostAsApprovedShop && !$canPostAsVerifiedRider) {
            return response()->json([
                'message' => 'Complete your profile and verify your government ID before posting on Rider Buy & Sell.',
                'error_code' => 'RIDER_VERIFICATION_REQUIRED',
                'rider_verification_status' => $user->riderVerificationStatus(),
            ], 403);
        }

        if ($canPostAsAdmin) {
            $seller = $existingSeller ?? Seller::first();
            if (!$seller) {
                $seller = Seller::findOrCreatePersonalForUser($user);
            }
        } else {
            // Auto-creates a personal seller row on the rider's first listing
            $seller = $existingSeller ?? Seller::findOrCreatePersonalForUser($user);
        }

        // Anti-loophole cap: max 5 active listings for non-official / personal sellers
        if (!$canPostAsAdmin && !$seller->isApprovedPartnerShop()) {
            $activeListingsCount = $seller->parts()->where('status', 'available')->count();
            if ($activeListingsCount >= Part::MAX_PERSONAL_ACTIVE_LISTINGS) {
                return response()->json([
                    'message' => 'Casual riders can have up to ' . Part::MAX_PERSONAL_ACTIVE_LISTINGS . ' active listings at a time. Mark an item as sold, delete one, or upgrade to a Partner Motor Shop for unlimited inventory.',
                    'error_code' => 'LISTING_LIMIT_REACHED',
                    'active_count' => $activeListingsCount,
                    'max_active_listings' => Part::MAX_PERSONAL_ACTIVE_LISTINGS,
                ], 422);
            }
        }

        $fields = $request->safe()->except(['images', 'new_images', 'remove_image_ids', 'primary_image_id']);
        $fields['seller_id'] = $seller->id;
        $fields['location'] = $fields['location'] ?? ($user->address ?: $seller->address);

        if (!empty($fields['user_motorcycle_id'])) {
            $ownsBike = UserMotorcycle::where('id', $fields['user_motorcycle_id'])
                ->where('user_id', $user->id)
                ->exists();

            if (!$ownsBike && !$canPostAsAdmin) {
                return response()->json([
                    'message' => 'You can only link a motorcycle from your own garage.',
                ], 422);
            }
        }

        if (($fields['listing_type'] ?? Part::LISTING_TYPE_PART) === Part::LISTING_TYPE_MOTORCYCLE) {
            $fields['stock_quantity'] = 1;
            $fields['is_universal'] = false;
        }

        if (!$canPostAsAdmin && $seller->isPersonalSeller()) {
            $fields['status'] = 'available';
            $fields['stock_quantity'] = max(1, (int) ($fields['stock_quantity'] ?? 1));
        }

        try {
            $part = Part::storeWithImages($fields, $request->file('images'));
            $part->load($this->listingRelations());

            return response()->json([
                'message' => 'Listing posted successfully.',
                'data' => new PartResource($part),
            ], 201);
        } catch (Exception $e) {
            Log::error('Error Listing Part Failed: ' . $e->getMessage());

            return response()->json([
                'message' => 'Error creating listing.',
                'error' => config('app.debug') ? $e->getMessage() : 'Server Error',
            ], 500);
        }
    }

    public function show(Request $request, Part $part)
    {
        $authUser = $request->user('sanctum');
        if ($request->filled('motorcycle_id') && $authUser) {
            $matchedBike = UserMotorcycle::with('brand')
                ->where('id', $request->integer('motorcycle_id'))
                ->where('user_id', $authUser->id)
                ->first();

            if ($matchedBike) {
                $request->attributes->set('matched_motorcycle', $matchedBike);
            }
        }

        $part->load($this->listingRelations());

        return new PartResource($part);
    }

    public function update(PartRequest $request, Part $part)
    {
        $this->authorize('update', $part);

        $user = $request->user();
        $fields = $request->safe()->except(['images', 'new_images', 'remove_image_ids', 'primary_image_id']);

        if (!empty($fields['user_motorcycle_id'])) {
            $ownsBike = UserMotorcycle::where('id', $fields['user_motorcycle_id'])
                ->where('user_id', $user->id)
                ->exists();

            if (!$ownsBike && !$user->isAdmin()) {
                return response()->json([
                    'message' => 'You can only link a motorcycle from your own garage.',
                ], 422);
            }
        }

        // Enforce 5-listing cap if a personal seller re-activates a sold listing
        if (
            isset($fields['status'])
            && $fields['status'] === 'available'
            && $part->status !== 'available'
            && !$user->isAdmin()
            && !$part->seller?->isApprovedPartnerShop()
        ) {
            $activeCount = $part->seller->parts()->where('status', 'available')->count();
            if ($activeCount >= Part::MAX_PERSONAL_ACTIVE_LISTINGS) {
                return response()->json([
                    'message' => 'You already have ' . Part::MAX_PERSONAL_ACTIVE_LISTINGS . ' active listings. Mark another item as sold before re-listing this one.',
                    'error_code' => 'LISTING_LIMIT_REACHED',
                ], 422);
            }
        }

        $removeIds = $request->input('remove_image_ids', $request->input('remove_images', []));
        $removeIds = is_array($removeIds) ? array_map('intval', $removeIds) : [];
        $newFiles = $request->file('new_images') ?? $request->file('images') ?? [];
        if (!is_array($newFiles)) {
            $newFiles = $newFiles ? [$newFiles] : [];
        }

        // Enforce max 5 total images per listing
        $existingCount = $part->images()->count();
        $removableCount = empty($removeIds) ? 0 : $part->images()->whereIn('id', $removeIds)->count();
        if (($existingCount - $removableCount + count($newFiles)) > Part::MAX_IMAGES_PER_LISTING) {
            return response()->json([
                'message' => 'Each listing can have at most ' . Part::MAX_IMAGES_PER_LISTING . ' photos.',
            ], 422);
        }

        try {
            $part->updateWithImages(
                $fields,
                $newFiles,
                $removeIds,
                $request->input('primary_image_id')
            );

            $part->load($this->listingRelations());

            return response()->json([
                'message' => 'Listing updated successfully.',
                'data' => new PartResource($part),
            ], 200);
        } catch (Exception $e) {
            Log::error('Updating Part Failed: ' . $e->getMessage());

            return response()->json([
                'message' => 'Error updating listing.',
                'error' => config('app.debug') ? $e->getMessage() : 'Server Error',
            ], 500);
        }
    }

    /**
     * Quick status toggle for owners (available <-> sold).
     */
    public function updateStatus(Request $request, Part $part)
    {
        $this->authorize('update', $part);

        $validated = $request->validate([
            'status' => ['required', 'in:available,sold'],
        ]);

        $user = $request->user();

        if (
            $validated['status'] === 'available'
            && $part->status !== 'available'
            && !$user->isAdmin()
            && !$part->seller?->isApprovedPartnerShop()
        ) {
            $activeCount = $part->seller->parts()->where('status', 'available')->count();
            if ($activeCount >= Part::MAX_PERSONAL_ACTIVE_LISTINGS) {
                return response()->json([
                    'message' => 'You already have ' . Part::MAX_PERSONAL_ACTIVE_LISTINGS . ' active listings. Mark another item as sold first.',
                    'error_code' => 'LISTING_LIMIT_REACHED',
                ], 422);
            }
        }

        $updates = ['status' => $validated['status']];
        if ($validated['status'] === 'sold') {
            $updates['stock_quantity'] = 0;
        } elseif ((int) $part->stock_quantity === 0) {
            $updates['stock_quantity'] = 1;
        }

        $part->update($updates);
        $part->load($this->listingRelations());

        return response()->json([
            'message' => $validated['status'] === 'sold' ? 'Listing marked as sold.' : 'Listing is available again.',
            'data' => new PartResource($part),
        ], 200);
    }

    public function destroy(Part $part)
    {
        $this->authorize('delete', $part);

        $part->load('images');
        $paths = $part->images->pluck('path')->all();

        DB::beginTransaction();

        try {
            $part->images()->delete();
            $part->delete();
            DB::commit();

            if (!empty($paths)) {
                Storage::disk('public')->delete($paths);
            }

            return response()->json([
                'message' => 'Listing and associated images deleted successfully.',
                'id' => $part->id,
            ], 200);
        } catch (Exception $e) {
            DB::rollBack();
            Log::error('Delete Part Failed: ' . $e->getMessage());

            return response()->json([
                'message' => 'Deleting listing failed.',
                'error' => config('app.debug') ? $e->getMessage() : 'Server Error',
            ], 500);
        }
    }
    private function listingRelations(): array
    {
        return [
            'seller.user',
            'category',
            'brand',
            'images',
            'compatibilities.brand',
            'userMotorcycle' => fn ($q) => $q
                ->with(['ltoCompliances' => fn ($lto) => $lto->where('status', 'approved')->latest('verified_at')])
                ->withCount(['maintenanceLogs', 'personalMaintenanceEntries']),
        ];
    }
}