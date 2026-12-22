<?php

namespace App\Services\Sales;

use App\Enums\SaleChannel;
use Modules\People\Entities\Customer;
use Modules\Quotation\Entities\Quotation;
use Modules\Sale\Entities\Sale;

class SaleChannelService
{
    /**
     * Resolve the channel for a new sale or quotation.
     *
     * Explicit channel wins. Otherwise a B2B customer selects B2B.
     * Everything else defaults to B2C so wholesale stays optional.
     */
    public function resolve(
        mixed $channel,
        ?Customer $customer = null,
        SaleChannel $fallback = SaleChannel::B2C
    ): SaleChannel {
        if (SaleChannel::isValid($channel)) {
            return SaleChannel::normalize($channel, $fallback);
        }

        if ($customer?->isB2B()) {
            return SaleChannel::B2B;
        }

        return $fallback;
    }

    public function resolveForUpdate(mixed $channel, ?Customer $customer, Sale|Quotation $sale): SaleChannel
    {
        $fallback = $sale->saleChannel();

        if (SaleChannel::isValid($channel)) {
            return SaleChannel::normalize($channel, $fallback);
        }

        if ($customer?->isB2B()) {
            return SaleChannel::B2B;
        }

        return $fallback;
    }

    public function defaultChannel(): SaleChannel
    {
        $configured = settings()->default_sale_channel ?? SaleChannel::B2C->value;

        return SaleChannel::normalize($configured, SaleChannel::B2C);
    }

    public function b2bEnabled(): bool
    {
        return (bool) (settings()->enable_b2b ?? true);
    }
}
