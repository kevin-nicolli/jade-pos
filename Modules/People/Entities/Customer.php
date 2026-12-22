<?php

namespace Modules\People\Entities;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\SoftDeletes;

class Customer extends Model
{

    use HasFactory, SoftDeletes;

    protected $guarded = [];

    protected $casts = [
        'customer_type' => \App\Enums\SaleChannel::class,
        'credit_terms_days' => 'integer',
    ];

    protected $attributes = [
        'customer_type' => 'b2c',
    ];

    public function saleChannel(): \App\Enums\SaleChannel
    {
        return $this->customer_type instanceof \App\Enums\SaleChannel
            ? $this->customer_type
            : \App\Enums\SaleChannel::normalize($this->customer_type);
    }

    public function isB2B(): bool
    {
        return $this->saleChannel() === \App\Enums\SaleChannel::B2B;
    }

    protected static function newFactory() {
        return \Modules\People\Database\factories\CustomerFactory::new();
    }

}
