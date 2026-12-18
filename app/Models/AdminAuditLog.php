<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AdminAuditLog extends Model
{
    protected $fillable = [
        'admin_id',
        'action',
        'target_type',
        'target_id',
        'payload_before',
        'payload_after',
        'notes',
        'ip_address',
    ];

    protected $casts = [
        'payload_before' => 'array',
        'payload_after' => 'array',
    ];

    public function admin(): BelongsTo
    {
        return $this->belongsTo(User::class, 'admin_id');
    }

    public static function record(
        string $action,
        Model $target,
        ?array $before = null,
        ?array $after = null,
        ?string $notes = null,
        ?int $adminId = null
    ): self {
        return self::create([
            'admin_id' => $adminId ?? auth()->id(),
            'action' => $action,
            'target_type' => class_basename($target),
            'target_id' => $target->getKey(),
            'payload_before' => $before,
            'payload_after' => $after,
            'notes' => $notes,
            'ip_address' => request()?->ip(),
        ]);
    }
}