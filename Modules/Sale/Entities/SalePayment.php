<?php

namespace Modules\Sale\Entities;

use App\Support\Audit\Auditable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

class SalePayment extends Model
{

    use Auditable, HasFactory, SoftDeletes;

    protected $guarded = [];

    public function sale()
    {
        return $this->belongsTo(Sale::class, 'sale_id', 'id');
    }

    public function setAmountAttribute($value)
    {
        $this->attributes['amount'] = (int) round(((float) $value) * 100, 0, PHP_ROUND_HALF_UP);
    }

    public function getAmountAttribute($value)
    {
        return $value / 100;
    }

    public function getDateAttribute($value)
    {
        return Carbon::parse($value)->format('d M, Y');
    }

    public function scopeBySale($query)
    {
        return $query->where('sale_id', request()->route('sale_id'));
    }
}
