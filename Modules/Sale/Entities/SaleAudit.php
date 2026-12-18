<?php

namespace Modules\Sale\Entities;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;

#[Table('sale_audits')]
#[Fillable([
    'sale_id',
    'action',
    'from_status',
    'to_status',
    'user_id',
    'reason',
    'metadata',
])]
class SaleAudit extends Model
{
    protected $casts = [
        'metadata' => 'array',
    ];

    public function sale()
    {
        return $this->belongsTo(Sale::class, 'sale_id', 'id');
    }
}
