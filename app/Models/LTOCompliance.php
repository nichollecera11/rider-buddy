<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class LTOCompliance extends Model
{
    /** @use HasFactory<\Database\Factories\LTOComplianceFactory> */
    use HasFactory;

    protected $fillable = [
        'user_motorcycle_id',
        'mv_file_number',
        'cr_number',
        'or_number',
        'or_date',
        'lto_field_office',
        'plate_number',
        'engine_number',
        'chassis_number',
        'registration_expiry',
        'file_path',
        'cr_file_path',
        'or_file_path',
        'status',
        'rejection_reason',
        'remarks',
        'verified_by',
        'verified_at',
    ];

    protected $hidden = [
        'file_path',
        'cr_file_path',
        'or_file_path',
    ];

    protected $appends = [
        'has_cr_document',
        'has_or_document',
    ];

    protected $casts = [
        'or_date' => 'date',
        'registration_expiry' => 'date',
        'verified_at' => 'datetime',
    ];
    public function verifier()
    {
        return $this->belongsTo(User::class, 'verified_by');
    }
    public function user_motorcycle()
    {
        return $this->belongsTo(UserMotorcycle::class, 'user_motorcycle_id');
    }
    // public function media(): HasMany {
    //     return $this->hasMany(UserMotorcycleMedia::class, 'user_motorcycle_id', 'user_motorcycle_id');
    // }

    public function media()
    {
        return $this->hasMany(LTOComplianceMedia::class);
    }
    public function isPending(): bool
    {
        return $this->status === 'pending';
    }
    public function resolveDocumentPath(string $slot): ?string
    {
        $slot = strtolower($slot);

        if ($slot === 'cr') {
            return $this->cr_file_path
                ?: $this->media()->whereIn('document_type', ['CR', 'OR_CR'])->value('file_path')
                ?: $this->file_path;
        }

        if ($slot === 'or') {
            return $this->or_file_path
                ?: $this->media()->whereIn('document_type', ['OR', 'OR_CR'])->value('file_path')
                ?: $this->file_path;
        }

        return null;
    }

    public function getHasCrDocumentAttribute(): bool
    {
        return filled($this->resolveDocumentPath('cr'));
    }

    public function getHasOrDocumentAttribute(): bool
    {
        return filled($this->resolveDocumentPath('or'));
    }
}
