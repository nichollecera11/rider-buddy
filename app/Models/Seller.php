<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Seller extends Model
{
    use HasFactory;

    public const TYPE_PERSONAL = 'personal';
    public const TYPE_PARTNER_SHOP = 'partner_shop';

    public const VERIFICATION_NONE = 'none';
    public const VERIFICATION_PENDING = 'pending';
    public const VERIFICATION_APPROVED = 'approved';
    public const VERIFICATION_REJECTED = 'rejected';

    protected $fillable = [
        'user_id',
        'seller_type',
        'shop_name',
        'address',
        'contact_number',
        'business_permit_no',
        'has_delivery',
        'description',
        'latitude',
        'longitude',
        'is_24_7',
        'commission_rate',
        'is_featured',
        'featured_until',
    ];

    protected $casts = [
        'is_verified' => 'boolean',
        'is_24_7' => 'boolean',
        'has_delivery' => 'boolean',
        'is_official_store' => 'boolean',
        'is_featured' => 'boolean',
        'featured_until' => 'datetime',
        'verified_at' => 'datetime',
        'commission_rate' => 'decimal:2',
        'latitude' => 'float',
        'longitude' => 'float',
    ];

    public function motorcycles()
    {
        return $this->hasMany(Motorcycle::class);
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function verifier()
    {
        return $this->belongsTo(User::class, 'verified_by');
    }

    public function parts()
    {
        return $this->hasMany(Part::class);
    }

    public function media()
    {
        return $this->hasMany(SellerMedia::class);
    }

    public function getAverageRatingAttribute()
    {
        return round($this->reviews()->avg('rating'), 1) ?: 0.0;
    }

    public function scopeWithDistance($query, $lat, $lng)
    {
        return $query->selectRaw(
            "*, (6371 * acos(cos(radians(?)) * cos(radians(latitude)) * cos(radians(longitude) - radians(?)) + sin(radians(?)) * sin(radians(latitude)))) AS distance",
            [$lat, $lng, $lat]
        );
    }

    public function reviews()
    {
        return $this->morphMany(Review::class, 'reviewable');
    }

    public function hasListings(): bool
    {
        return $this->motorcycles()->exists() || $this->parts()->exists();
    }

    public function partOrders()
    {
        return $this->hasMany(PartOrder::class);
    }

    public function isActivelyFeatured(): bool
    {
        if (!$this->is_featured) {
            return false;
        }

        return is_null($this->featured_until) || $this->featured_until->isFuture();
    }

    public function isPersonalSeller(): bool
    {
        return ($this->seller_type ?? self::TYPE_PARTNER_SHOP) === self::TYPE_PERSONAL;
    }

    public function isPartnerShop(): bool
    {
        return ($this->seller_type ?? self::TYPE_PARTNER_SHOP) === self::TYPE_PARTNER_SHOP;
    }

    public function isApprovedPartnerShop(): bool
    {
        return $this->isPartnerShop()
            && ($this->is_official_store || $this->is_verified || $this->verification_status === self::VERIFICATION_APPROVED);
    }

    /**
     * Formal checkout (PartOrder) is only allowed for partner motor shops,
     * never for casual peer-to-peer rider listings.
     */
    public function canAcceptFormalOrders(): bool
    {
        return !$this->isPersonalSeller();
    }

    /**
     * Auto-provisions a lightweight personal seller record the first time
     * a verified rider posts an item on Rider Buy & Sell.
     */
    public static function findOrCreatePersonalForUser(User $user): self
    {
        $existing = self::where('user_id', $user->id)->first();
        if ($existing) {
            return $existing;
        }

        $seller = new self([
            'user_id' => $user->id,
            'seller_type' => self::TYPE_PERSONAL,
            'shop_name' => $user->name,
            'address' => $user->address ?: 'Cagayan de Oro City',
            'contact_number' => $user->phone ?: 'Contact via Rider Buddy',
            'has_delivery' => false,
            'is_24_7' => false,
            'commission_rate' => 0.00,
        ]);

        $seller->is_verified = false;
        $seller->is_official_store = false;
        $seller->verification_status = self::VERIFICATION_NONE;
        $seller->save();

        return $seller;
    }
}