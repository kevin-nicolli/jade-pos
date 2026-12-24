<?php

namespace App\Ai\Tools\Analytics;

use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Ai\Tools\Request;
use Stringable;

class PaymentMixTool extends AnalyticsTool
{
    public function description(): Stringable|string
    {
        return 'Read-only aggregated payment method mix with sales amounts, transaction count, percentage share and open credit (utang) balance for the selected date range. Returns aggregates only and never customer identities.';
    }

    public function handle(Request $request): Stringable|string
    {
        return $this->json($this->rangeMeta() + $this->analytics()->paymentMix($this->range));
    }

    public function schema(JsonSchema $schema): array
    {
        return [];
    }
}
