<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\JsonApi\JsonApiResource;

class SettingResource extends JsonApiResource
{
    public function toId(Request $request): string
    {
        return (string) $this->id;
    }

    public function toType(Request $request): string
    {
        return 'settings';
    }

    public function toAttributes(Request $request): array
    {
        return [
            'company_name' => $this->company_name,
            'company_email' => $this->company_email,
            'company_phone' => $this->company_phone,
            'company_address' => $this->company_address,
            'company_logo' => brand_logo_url($this->site_logo, false),
            'receipt_show_logo' => (bool) ($this->receipt_show_logo ?? true),
            'notification_email' => $this->notification_email,
            'footer_text' => $this->footer_text,
            'default_currency_id' => $this->default_currency_id,
            'default_currency_position' => $this->default_currency_position,
            'timezone' => $this->timezone ?: 'Asia/Manila',
            'enable_pos' => (bool) $this->enable_pos,
            'enable_order_tax' => (bool) $this->enable_order_tax,
            'enable_order_discount' => (bool) $this->enable_order_discount,
            'enable_shipping' => (bool) $this->enable_shipping,
            'enable_b2b' => (bool) $this->enable_b2b,
            'default_sale_channel' => $this->default_sale_channel ?: 'b2c',
            'tax_type' => $this->tax_type ?: 'vat',
            'pos_redirect_route' => $this->pos_redirect_route,
            'currency' => $this->relationLoaded('currency') && $this->currency ? [
                'id' => $this->currency->id,
                'currency_name' => $this->currency->currency_name,
                'code' => $this->currency->code,
                'symbol' => $this->currency->symbol,
                'thousand_separator' => $this->currency->thousand_separator,
                'decimal_separator' => $this->currency->decimal_separator,
            ] : null,
            'created_at' => optional($this->created_at)->toIso8601String(),
            'updated_at' => optional($this->updated_at)->toIso8601String(),
            'deleted_at' => null,
        ];
    }

    public function toRelationships(Request $request): array
    {
        return [];
    }
}
