<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class PartOrder extends Model
{
    use HasFactory;

    public const STATUS_PENDING = 'pending';
    public const STATUS_CONFIRMED = 'confirmed';
    public const STATUS_READY = 'ready';
    public const STATUS_COMPLETED = 'completed';
    public const STATUS_CANCELLED = 'cancelled';

    public const FULFILLMENT_PICKUP = 'pickup';
    public const FULFILLMENT_MECHANIC_INSTALL = 'mechanic_install';

    protected $fillable = [
        'order_number',
        'user_id',
        'seller_id',
        'user_motorcycle_id',
        'fulfillment_type',
        'status',
        'subtotal',
        'platform_commission_rate',
        'platform_commission_amount',
        'total_amount',
        'notes',
        'cancelled_reason',
        'cancelled_at',
        'completed_at',
    ];

    protected $casts = [
        'subtotal' => 'decimal:2',
        'platform_commission_rate' => 'decimal:2',
        'platform_commission_amount' => 'decimal:2',
        'total_amount' => 'decimal:2',
        'cancelled_at' => 'datetime',
        'completed_at' => 'datetime',
    ];

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function seller()
    {
        return $this->belongsTo(Seller::class);
    }

    public function motorcycle()
    {
        return $this->belongsTo(UserMotorcycle::class, 'user_motorcycle_id');
    }

    public function items()
    {
        return $this->hasMany(PartOrderItem::class);
    }

    public function canBeCancelledByRider(): bool
    {
        return in_array($this->status, [self::STATUS_PENDING, self::STATUS_CONFIRMED], true);
    }
}