<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Conversation extends Model
{
    use HasFactory;

    public const TYPE_CONSULTATION = 'consultation';
    public const TYPE_MARKETPLACE = 'marketplace';

    // Consultation threads stay open 48h after completion/cancellation for receipts & follow-ups
    public const CONSULTATION_LOCK_GRACE_HOURS = 48;

    protected $fillable = [
        'type',
        'consultation_id',
        'seller_id',
        'part_id',
        'rider_id',
        'counterpart_user_id',
        'last_message_at',
        'last_message_preview',
        'locked_at',
    ];

    protected $casts = [
        'last_message_at' => 'datetime',
        'locked_at' => 'datetime',
    ];

    public function consultation(): BelongsTo
    {
        return $this->belongsTo(Consultation::class);
    }

    public function seller(): BelongsTo
    {
        return $this->belongsTo(Seller::class);
    }

    public function part(): BelongsTo
    {
        return $this->belongsTo(Part::class);
    }

    public function rider(): BelongsTo
    {
        return $this->belongsTo(User::class, 'rider_id');
    }

    public function counterpart(): BelongsTo
    {
        return $this->belongsTo(User::class, 'counterpart_user_id');
    }

    public function messages(): HasMany
    {
        return $this->hasMany(Message::class);
    }

    public function latestMessage(): HasOne
    {
        return $this->hasOne(Message::class)->latestOfMany('id');
    }

    public function scopeForUser(Builder $query, int $userId): Builder
    {
        return $query->where(function (Builder $q) use ($userId) {
            $q->where('rider_id', $userId)
                ->orWhere('counterpart_user_id', $userId);
        });
    }

    public function hasParticipant(int $userId): bool
    {
        return (int) $this->rider_id === $userId
            || (int) $this->counterpart_user_id === $userId;
    }

    public function recipientIdFor(int $senderId): int
    {
        return (int) $this->rider_id === $senderId
            ? (int) $this->counterpart_user_id
            : (int) $this->rider_id;
    }

    public function isLocked(): bool
    {
        if ($this->locked_at !== null && $this->locked_at->isPast()) {
            return true;
        }

        if ($this->type === self::TYPE_CONSULTATION) {
            $this->loadMissing('consultation');
            $consultation = $this->consultation;

            if ($consultation && in_array($consultation->status, ['completed', 'cancelled'], true)) {
                $closedAt = $consultation->updated_at;
                if ($closedAt && $closedAt->lte(now()->subHours(self::CONSULTATION_LOCK_GRACE_HOURS))) {
                    return true;
                }
            }
        }

        return false;
    }
}