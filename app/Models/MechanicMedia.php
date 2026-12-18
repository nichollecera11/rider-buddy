<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class MechanicMedia extends Model
{
    /** @use HasFactory<\Database\Factories\MechanicMediaFactory> */
    use HasFactory;

    public const PUBLIC_COLLECTIONS = [
        'profile',
        'shop_photo',
    ];

    public const PRIVATE_COLLECTIONS = [
        'gov_id_front',
        'gov_id_back',
        'selfie_with_id',
        'mechanic_certificate',
        'nbi_clearance',
    ];

    protected $fillable = [
        'mechanic_id',
        'file_path',
        'file_type',
        'collection',
    ];

    public function mechanic()
    {
        return $this->belongsTo(Mechanic::class);
    }

    public function isPrivate(): bool
    {
        return in_array($this->collection, self::PRIVATE_COLLECTIONS, true);
    }

    public function disk(): string
    {
        return $this->isPrivate() ? 'private' : 'public';
    }
}