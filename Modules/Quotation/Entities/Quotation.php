<?php

namespace Modules\Quotation\Entities;

use App\Support\Audit\Auditable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;
use Modules\People\Entities\Customer;

class Quotation extends Model
{
    use Auditable, HasFactory, SoftDeletes;

    protected $guarded = [];

    protected $casts = [
        'sale_channel' => \App\Enums\SaleChannel::class,
    ];

    protected $attributes = [
        'sale_channel' => 'b2c',
    ];

    public function saleChannel(): \App\Enums\SaleChannel
    {
        return $this->sale_channel instanceof \App\Enums\SaleChannel
            ? $this->sale_channel
            : \App\Enums\SaleChannel::normalize($this->sale_channel);
    }

    public function isB2B(): bool
    {
        return $this->saleChannel() === \App\Enums\SaleChannel::B2B;
    }

    public function quotationDetails() {
        return $this->hasMany(QuotationDetails::class, 'quotation_id', 'id');
    }

    public function customer() {
        return $this->belongsTo(Customer::class, 'customer_id', 'id');
    }

    public static function boot() {
        parent::boot();

        static::creating(function ($model) {
            $number = Quotation::max('id') + 1;
            $model->reference = make_reference_id('QT', $number);
            if (!$model->sale_channel) {
                $model->sale_channel = \App\Enums\SaleChannel::B2C->value;
            }
        });
    }

    public function getDateAttribute($value) {
        return Carbon::parse($value)->format('d M, Y');
    }

    public function getShippingAmountAttribute($value) {
        return $value / 100;
    }

    public function getPaidAmountAttribute($value) {
        return $value / 100;
    }

    public function getTotalAmountAttribute($value) {
        return $value / 100;
    }

    public function getDueAmountAttribute($value) {
        return $value / 100;
    }

    public function getTaxAmountAttribute($value) {
        return $value / 100;
    }

    public function getDiscountAmountAttribute($value) {
        return $value / 100;
    }
}
