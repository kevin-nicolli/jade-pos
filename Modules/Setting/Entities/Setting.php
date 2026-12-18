<?php

namespace Modules\Setting\Entities;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Modules\Currency\Entities\Currency;

#[Table('settings')]
#[Fillable([
    'company_name',
    'company_email',
    'company_phone',
    'site_logo',
    'default_currency_id',
    'default_currency_position',
    'notification_email',
    'footer_text',
    'company_address',
    'enable_pos',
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

    public function currency()
    {
        return $this->belongsTo(Currency::class, 'default_currency_id', 'id');
    }
}
