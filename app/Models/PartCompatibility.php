<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class PartCompatibility extends Model
{
    use HasFactory;

    protected $fillable = [
        'part_id',
        'brand_id',
        'model_keyword',
        'engine_capacity_min',
        'engine_capacity_max',
    ];

    protected $casts = [
        'engine_capacity_min' => 'integer',
        'engine_capacity_max' => 'integer',
    ];

    public function part()
    {
        return $this->belongsTo(Part::class);
    }

    public function brand()
    {
        return $this->belongsTo(Brand::class);
    }
}