<?php

namespace Modules\Setting\Entities;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;
use Modules\Currency\Entities\Currency;

#[Table('settings')]
#[Fillable([
    'company_name',
    'company_email',
    'company_phone',
    'tin',
    'tax_type',
    'branch_address',
    'min',
    'serial_number',
    'ptu_ac_number',
    'ptu_issued_at',
    'terminal_code',
    'invoice_sequence',
    'site_logo',
    'receipt_show_logo',
    'default_currency_id',
    'default_currency_position',
    'timezone',
    'notification_email',
    'footer_text',
    'company_address',
    'enable_pos',
    'enable_ai_insights',
    'enable_b2b',
    'default_sale_channel',
    'enable_order_tax',
    'enable_order_discount',
    'enable_shipping',
    'updated_by',
    'pos_redirect_route',
])]
class Setting extends Model
{
    use HasFactory;

    protected $with = ['currency'];

    protected $casts = [
        'receipt_show_logo' => 'boolean',
        'enable_pos' => 'boolean',
        'enable_b2b' => 'boolean',
        'enable_order_tax' => 'boolean',
        'enable_order_discount' => 'boolean',
        'enable_shipping' => 'boolean',
        'ptu_issued_at' => 'date',
        'invoice_sequence' => 'integer',
    ];

    protected $attributes = [
        'tax_type' => 'vat',
        'invoice_sequence' => 0,
        'enable_b2b' => true,
        'default_sale_channel' => 'b2c',
        'receipt_show_logo' => true,
        'timezone' => 'Asia/Manila',
    ];

    protected static function booted(): void
    {
        $forget = static fn () => Cache::forget('settings');

        static::saved($forget);
        static::deleted($forget);
    }

    public function currency()
    {
        return $this->belongsTo(Currency::class, 'default_currency_id', 'id');
    }

    public static function aiInsightsEnabled(): bool
    {
        try {
            $value = settings()->enable_ai_insights;
        } catch (\Throwable) {
            return (bool) config('ai.insights.enabled', false);
        }

        if ($value === null || $value === '') {
            return (bool) config('ai.insights.enabled', false);
        }

        return filter_var($value, FILTER_VALIDATE_BOOLEAN);
    }
}
