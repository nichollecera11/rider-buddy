<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class PartOrderItem extends Model
{
    use HasFactory;

    protected $fillable = [
        'part_order_id',
        'part_id',
        'part_name_snapshot',
        'unit_price',
        'quantity',
        'line_total',
    ];

    protected $casts = [
        'unit_price' => 'decimal:2',
        'quantity' => 'integer',
        'line_total' => 'decimal:2',
    ];

    public function order()
    {
        return $this->belongsTo(PartOrder::class, 'part_order_id');
    }

    public function part()
    {
        return $this->belongsTo(Part::class);
    }
}