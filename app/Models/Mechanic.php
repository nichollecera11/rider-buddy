<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use App\Models\Review;

class Mechanic extends Model
{
    use HasFactory;
    protected $fillable = [
        'user_id',
        'name',
        'shop_name',
        'address',
        'bio',
        'specialization',
        'contact_number',
        'emergency_contact',
        'years_experience',
        'is_available',
        'diagnostic_fee_base',
        'latitude',
        'longitude',
        'service_fee_starts_at',
        'is_24_7',
        'offers_towing',
        'offers_vulcanizing',
        'offers_mobile_rescue',
        'is_verified',
        'verification_status',
        'gov_id_type',
        'phone_verified_at',
        'verified_by',
        'verified_at',
        'rejection_reason',
    ];

    protected $attributes = [
        'offers_vulcanizing' => false,
        'offers_mobile_rescue' => true,
    ];

    protected $casts = [
        'is_verified' => 'boolean',
        'is_available' => 'boolean',
        'is_24_7' => 'boolean',
        'offers_towing' => 'boolean',
        'offers_vulcanizing' => 'boolean',
        'offers_mobile_rescue' => 'boolean',
        'verified_at' => 'datetime',
        'phone_verified_at' => 'datetime',

        // Mao ni ang importante para sa kwarta:
        'diagnostic_fee_base' => 'decimal:2',
        'service_fee_starts_at' => 'decimal:2',

        'latitude' => 'float',
        'longitude' => 'float',
    ];

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function verifiedBy()
    {
        return $this->belongsTo(User::class, 'verified_by');
    }

    public function isPending(): bool
    {
        return ($this->verification_status ?? 'pending') === 'pending';
    }

    public function isApproved(): bool
    {
        return (bool) $this->is_verified && $this->verification_status === 'approved';
    }

    public function isRejected(): bool
    {
        return $this->verification_status === 'rejected';
    }
    public function profilePicture()
    {
        return $this->hasOne(MechanicMedia::class)->where('collection', 'profile');
    }

    // 1. DEDICATED MEDIA (Dili na Polymorphic)
    public function media()
    {
        // Gamita ang imong bag-ong MechanicMedia model
        return $this->hasMany(MechanicMedia::class);
    }

    // 3. DISTANCE CALCULATION (Perfect na ni!)

    public function scopeWithDistance($query, $lat, $lng)
    {
        $connection = $query->getConnection();

        if ($connection->getDriverName() === 'sqlite') {
            // Approximate distance for SQLite tests.
            // One degree of latitude is approximately 111 km.
            // Longitude distance varies with latitude.
            $latKm = 111.0;
            $lngKm = max(111.0 * cos(deg2rad((float) $lat)), 0.01);

            return $query->selectRaw(
                'mechanics.*,
            (((latitude - ?) * ?) * ((latitude - ?) * ?)
            + ((longitude - ?) * ?) * ((longitude - ?) * ?)) AS distance',
                [
                    $lat,
                    $latKm,
                    $lat,
                    $latKm,
                    $lng,
                    $lngKm,
                    $lng,
                    $lngKm,
                ]
            );
        }

        // Exact spherical distance calculation for MySQL/MariaDB.
        return $query->selectRaw(
            'mechanics.*,
        (6371 * acos(
            LEAST(1, GREATEST(-1,
                cos(radians(?))
                * cos(radians(latitude))
                * cos(radians(longitude) - radians(?))
                + sin(radians(?)) * sin(radians(latitude))
            ))
        )) AS distance',
            [$lat, $lng, $lat]
        );
    }


    // 4. RATING ATTRIBUTE (With Safe Null Handling)
    public function getAverageRatingAttribute()
    {
        // I-check nato kung na-load na ba ang reviews para dili sige'g query
        if (!$this->relationLoaded('reviews')) {
            return (float) ($this->rating ?? 0); // Gamita ang cached rating sa table kung wala na-load
        }

        return round($this->reviews->avg('rating'), 1) ?: 0.0;
    }

    public function diagnosticReports()
    {
        return $this->hasMany(DiagnosticReport::class);
    }
    protected static function booted(): void
    {
        static::saving(function (Mechanic $mechanic) {
            if ($mechanic->isDirty('is_verified') && !$mechanic->isDirty('verification_status')) {
                if ($mechanic->is_verified) {
                    $mechanic->verification_status = 'approved';
                } elseif ($mechanic->verification_status === 'approved') {
                    $mechanic->verification_status = 'pending';
                }
            }

            if ($mechanic->isDirty('verification_status') && !$mechanic->isDirty('is_verified')) {
                $mechanic->is_verified = $mechanic->verification_status === 'approved';
            }
        });
    }
    public function publicMedia()
    {
        return $this->hasMany(MechanicMedia::class)
            ->whereIn('collection', MechanicMedia::PUBLIC_COLLECTIONS);
    }

    public function verificationDocuments()
    {
        return $this->hasMany(MechanicMedia::class)
            ->whereIn('collection', MechanicMedia::PRIVATE_COLLECTIONS);
    }
    public function wallet()
    {
        return $this->hasOne(MechanicWallet::class);
    }

    public function topupRequests()
    {
        return $this->hasMany(WalletTopupRequest::class)->latest();
    }
    public function reviews()
    {
        return $this->morphMany(Review::class, 'reviewable');
    }
}
