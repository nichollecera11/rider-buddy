<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class MechanicWallet extends Model
{
    public const MIN_ONLINE_BALANCE = 50.00;
    public const STARTER_BONUS_AMOUNT = 200.00;
    public const DEFAULT_COMMISSION_RATE = 0.10; // 10% platform fee

    protected $fillable = [
        'mechanic_id',
        'balance',
        'total_topups',
        'total_fees_deducted',
        'is_frozen',
    ];

    protected $casts = [
        'balance' => 'decimal:2',
        'total_topups' => 'decimal:2',
        'total_fees_deducted' => 'decimal:2',
        'is_frozen' => 'boolean',
    ];

    public function mechanic(): BelongsTo
    {
        return $this->belongsTo(Mechanic::class);
    }

    public function transactions(): HasMany
    {
        return $this->hasMany(WalletTransaction::class)->latest();
    }

    public function hasSufficientBalance(): bool
    {
        return !$this->is_frozen && (float) $this->balance >= self::MIN_ONLINE_BALANCE;
    }
}