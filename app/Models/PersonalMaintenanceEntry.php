<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class PersonalMaintenanceEntry extends Model
{
    use SoftDeletes;

    protected $fillable = [
        'service_type',
        'description',
        'odometer_reading',
        'service_date',
        'cost',
    ];

    protected function casts(): array
    {
        return [
            'service_date' => 'date',
            'odometer_reading' => 'integer',
            'cost' => 'decimal:2',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function motorcycle(): BelongsTo
    {
        return $this->belongsTo(
            UserMotorcycle::class,
            'user_motorcycle_id'
        )->withTrashed();
    }
}
