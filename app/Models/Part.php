<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class Part extends Model
{
    use HasFactory;
    use SoftDeletes;

    public const MAX_PERSONAL_ACTIVE_LISTINGS = 5;
    public const MAX_IMAGES_PER_LISTING = 5;
    public const LISTING_TYPE_PART = 'part';
    public const LISTING_TYPE_MOTORCYCLE = 'motorcycle';

    protected $fillable = [
        'seller_id',
        'category_id',
        'brand_id',
        'slug',
        'part_name',
        'part_number',
        'type',
        'condition',
        'price',
        'is_negotiable',
        'stock_quantity',
        'oem_compatibility',
        'is_universal',
        'dimensions',
        'is_open_for_swap',
        'swap_preferences',
        'description',
        'location',
        'status',
        'main_image',
        'listing_type',
        'year_model',
        'odometer_km',
        'engine_cc',
        'transmission',
        'papers_status',
        'user_motorcycle_id',
    ];

    protected $casts = [
        'price' => 'decimal:2',
        'stock_quantity' => 'integer',
        'is_negotiable' => 'boolean',
        'is_universal' => 'boolean',
        'is_open_for_swap' => 'boolean',
        'year_model' => 'integer',
        'odometer_km' => 'integer',
        'engine_cc' => 'integer',
        'user_motorcycle_id' => 'integer',
    ];

    protected static function boot()
    {
        parent::boot();

        static::creating(function ($part) {
            if (empty($part->slug)) {
                $part->slug = Str::slug($part->part_name) . '-' . random_int(1000, 9999);
            }
            if (empty($part->status)) {
                $part->status = 'available';
            }
        });
    }

    public static function storeWithImages(array $data, $imageFiles = null): self
    {
        $storedPaths = [];

        try {
            return DB::transaction(function () use ($data, $imageFiles, &$storedPaths) {
                $part = self::create($data);

                if ($imageFiles) {
                    $files = is_array($imageFiles) ? $imageFiles : [$imageFiles];
                    foreach ($files as $index => $file) {
                        if (!$file) {
                            continue;
                        }
                        $path = $file->store('images/parts', 'public');
                        $storedPaths[] = $path;

                        $part->images()->create([
                            'path' => $path,
                            'is_primary' => $index === 0,
                        ]);
                    }
                }

                return $part;
            });
        } catch (\Throwable $e) {
            if (!empty($storedPaths)) {
                Storage::disk('public')->delete($storedPaths);
            }
            throw $e;
        }
    }

    public function updateWithImages(
        array $data,
        $newImages = null,
        ?array $removeImageIds = null,
        $primaryImageId = null
    ): self {
        $newStoredPaths = [];
        $pathsToDeleteAfterCommit = [];

        try {
            $updated = DB::transaction(function () use ($data, $newImages, $removeImageIds, $primaryImageId, &$newStoredPaths, &$pathsToDeleteAfterCommit) {
                if (!empty($data)) {
                    $this->update($data);
                }

                if (!empty($removeImageIds)) {
                    $imagesToRemove = $this->images()->whereIn('id', $removeImageIds)->get();
                    foreach ($imagesToRemove as $image) {
                        $pathsToDeleteAfterCommit[] = $image->path;
                        $image->delete();
                    }
                }

                if ($newImages) {
                    $files = is_array($newImages) ? $newImages : [$newImages];
                    foreach ($files as $file) {
                        if (!$file) {
                            continue;
                        }
                        $path = $file->store('images/parts', 'public');
                        $newStoredPaths[] = $path;

                        $this->images()->create([
                            'path' => $path,
                            'is_primary' => false,
                        ]);
                    }
                }

                if ($primaryImageId) {
                    $target = $this->images()->where('id', $primaryImageId)->first();
                    if ($target) {
                        $this->images()->update(['is_primary' => false]);
                        $target->update(['is_primary' => true]);
                    }
                }

                // Guarantee a primary image exists if at least one image remains
                if (!$this->images()->where('is_primary', true)->exists()) {
                    $firstImage = $this->images()->orderBy('id')->first();
                    if ($firstImage) {
                        $firstImage->update(['is_primary' => true]);
                    }
                }

                return $this;
            });

            if (!empty($pathsToDeleteAfterCommit)) {
                Storage::disk('public')->delete($pathsToDeleteAfterCommit);
            }

            return $updated;
        } catch (\Throwable $e) {
            if (!empty($newStoredPaths)) {
                Storage::disk('public')->delete($newStoredPaths);
            }
            throw $e;
        }
    }

    public function seller()
    {
        return $this->belongsTo(Seller::class);
    }

    public function category()
    {
        return $this->belongsTo(Category::class);
    }

    public function brand()
    {
        return $this->belongsTo(Brand::class);
    }
    public function isMotorcycle(): bool
    {
        return ($this->listing_type ?? self::LISTING_TYPE_PART) === self::LISTING_TYPE_MOTORCYCLE;
    }

    public function userMotorcycle()
    {
        return $this->belongsTo(UserMotorcycle::class);
    }

    public function images()
    {
        return $this->morphMany(Image::class, 'imageable');
    }

    public function compatibilities()
    {
        return $this->hasMany(PartCompatibility::class);
    }

    public function orderItems()
    {
        return $this->hasMany(PartOrderItem::class);
    }

    public function fitsMotorcycle(?UserMotorcycle $bike): bool
    {
        if (!$bike || $this->isMotorcycle()) {
            return false;
        }

        if (!$bike) {
            return false;
        }

        if ($this->is_universal) {
            return true;
        }

        $bikeModel = strtolower(trim((string) $bike->model));
        $bikeBrandName = strtolower(trim((string) ($bike->brand?->name ?? '')));
        $bikeCc = is_numeric($bike->engine_capacity) ? (int) $bike->engine_capacity : null;

        $compatibilities = $this->relationLoaded('compatibilities')
            ? $this->compatibilities
            : $this->compatibilities()->get();

        foreach ($compatibilities as $rule) {
            $brandOk = is_null($rule->brand_id) || ((int) $rule->brand_id === (int) $bike->brand_id);
            $keyword = strtolower(trim((string) ($rule->model_keyword ?? '')));
            $modelOk = $keyword === '' || ($bikeModel !== '' && str_contains($bikeModel, $keyword));

            $ccOk = true;
            if (!is_null($bikeCc)) {
                if (!is_null($rule->engine_capacity_min) && $bikeCc < $rule->engine_capacity_min) {
                    $ccOk = false;
                }
                if (!is_null($rule->engine_capacity_max) && $bikeCc > $rule->engine_capacity_max) {
                    $ccOk = false;
                }
            }

            if ($brandOk && $modelOk && $ccOk) {
                return true;
            }
        }

        $oem = strtolower(trim((string) ($this->oem_compatibility ?? '')));
        if ($oem !== '') {
            if ($bikeModel !== '' && str_contains($oem, $bikeModel)) {
                return true;
            }
            if ($bikeBrandName !== '' && str_contains($oem, $bikeBrandName) && $compatibilities->isEmpty()) {
                return true;
            }
        }

        return false;
    }
}