<?php

namespace Modules\Sale\Entities;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

#[Table('sales')]
#[Fillable([
    'date',
    'reference',
    'sale_channel',
    'client_uuid',
    'customer_id',
    'customer_name',
    'tax_percentage',
    'tax_amount',
    'discount_percentage',
    'discount_amount',
    'shipping_amount',
    'paid_amount',
    'total_amount',
    'due_amount',
    'change_amount',
    'status',
    'payment_status',
    'payment_method',
    'note',
    'held_at',
    'resumed_at',
    'voided_at',
    'voided_by',
    'void_reason',
    'created_by',
    'updated_by',
])]
class Sale extends Model
{
    use HasFactory, SoftDeletes;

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

    public static function normalizeChannel(?string $channel): string
    {
        $channel = strtolower(trim((string) $channel));

        return in_array($channel, ['all', 'b2c', 'b2b'], true) ? $channel : 'all';
    }

    /**
     * Canonical sale-level channel rule. A whole sale is B2B when its header
     * channel is B2B or any line is wholesale. All lines, costs, returns and
     * sale payments follow the parent sale's channel.
     */
    public static function b2bConditionSql(string $saleAlias = 'sales'): string
    {
        $saleAlias = preg_replace('/[^a-zA-Z0-9_]/', '', $saleAlias) ?: 'sales';

        return "(COALESCE({$saleAlias}.sale_channel, 'b2c') = 'b2b' OR EXISTS (SELECT 1 FROM sale_details AS channel_sd WHERE channel_sd.sale_id = {$saleAlias}.id AND channel_sd.is_wholesale = 1))";
    }

    public function scopeForChannel($query, ?string $channel)
    {
        $channel = self::normalizeChannel($channel);
        if (!in_array($channel, ['b2c', 'b2b'], true)) {
            return $query;
        }

        $b2b = function ($inner) {
            $inner->where('sale_channel', 'b2b')
                ->orWhereHas('saleDetails', fn ($details) => $details->where('is_wholesale', 1));
        };

        return $channel === 'b2b'
            ? $query->where($b2b)
            : $query->where(function ($inner) use ($b2b) {
                $inner->where('sale_channel', '!=', 'b2b')
                    ->whereDoesntHave('saleDetails', fn ($details) => $details->where('is_wholesale', 1));
            });
    }

    public function saleDetails()
    {
        return $this->hasMany(SaleDetails::class, 'sale_id', 'id');
    }

    public function salePayments()
    {
        return $this->hasMany(SalePayment::class, 'sale_id', 'id');
    }

    public function saleAudits()
    {
        return $this->hasMany(SaleAudit::class, 'sale_id', 'id');
    }

    public function audits()
    {
        return $this->saleAudits();
    }

    public static function boot()
    {
        parent::boot();

        static::creating(function ($model) {
            $number = Sale::max('id') + 1;
            $model->reference = make_reference_id('SL', $number);
            if (!$model->sale_channel) {
                $model->sale_channel = \App\Enums\SaleChannel::B2C->value;
            }
        });
    }

    public function scopeCompleted($query)
    {
        return $query->where('status', 'Completed');
    }

    public function getShippingAmountAttribute($value)
    {
        return $value / 100;
    }

    public function getPaidAmountAttribute($value)
    {
        return $value / 100;
    }

    public function getTotalAmountAttribute($value)
    {
        return $value / 100;
    }

    public function getDueAmountAttribute($value)
    {
        return $value / 100;
    }

    public function getChangeAmountAttribute($value)
    {
        return $value / 100;
    }

    public function getTaxAmountAttribute($value)
    {
        return $value / 100;
    }

    public function getDiscountAmountAttribute($value)
    {
        return $value / 100;
    }
}
