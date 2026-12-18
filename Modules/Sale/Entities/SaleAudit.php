<?php

namespace Modules\Sale\Entities;

use Illuminate\Database\Eloquent\Model;

class SaleAudit extends Model
{
    protected $table = 'sale_audits';

    protected $guarded = [];

    protected $casts = [
        'metadata' => 'array',
    ];

    public function sale()
    {
        return $this->belongsTo(Sale::class, 'sale_id', 'id');
    }
}
