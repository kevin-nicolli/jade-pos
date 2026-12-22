<?php

namespace Modules\SalesReturn\Entities;

use App\Support\Audit\Auditable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\SoftDeletes;
use Modules\Sale\Entities\Sale;

class SaleReturn extends Model
{
    use Auditable, HasFactory, SoftDeletes;

    protected $guarded = [];

    protected $casts = [
        'restock' => 'boolean',
    ];

    public function saleReturnDetails() {
        return $this->hasMany(SaleReturnDetail::class, 'sale_return_id', 'id');
    }

    public function saleReturnPayments() {
        return $this->hasMany(SaleReturnPayment::class, 'sale_return_id', 'id');
    }

    public static function boot() {
        parent::boot();

        static::creating(function ($model) {
            $number = SaleReturn::max('id') + 1;
            $model->reference = make_reference_id('SLRN', $number);;
        });
    }

    public function scopeCompleted($query) {
        return $query->where('status', 'Completed');
    }

    /**
     * Sale returns follow the parent sale channel. Legacy unlinked returns
     * default to B2C so B2C + B2B still equals All.
     */
    public function scopeForChannel($query, ?string $channel)
    {
        $channel = Sale::normalizeChannel($channel);
        if ($channel === 'all') {
            return $query;
        }

        $saleIds = Sale::query()->forChannel($channel)->select('id');

        if ($channel === 'b2b') {
            return $query->whereIn('sale_id', $saleIds);
        }

        return $query->where(function ($inner) use ($saleIds) {
            $inner->whereNull('sale_id')->orWhereIn('sale_id', $saleIds);
        });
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
