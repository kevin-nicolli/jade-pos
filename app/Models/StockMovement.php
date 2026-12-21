<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class StockMovement extends Model
{
    protected $fillable = [
        'product_id',
        'source_type',
        'source_id',
        'base_quantity_delta',
        'unit_cost',
        'user_id',
        'reason',
        'occurred_at',
    ];

    protected $casts = [
        'base_quantity_delta' => 'decimal:3',
        'unit_cost' => 'decimal:2',
        'occurred_at' => 'datetime',
    ];
}
