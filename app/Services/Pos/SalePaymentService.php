<?php

namespace App\Services\Pos;

use Illuminate\Support\Facades\Config;

class SalePaymentService
{
    public function totals(float|int|string $total, float|int|string $paid): array
    {
        $total = round((float) $total, 2);
        $paid = round((float) $paid, 2);

        $due = max(0.0, round($total - $paid, 2));
        $change = max(0.0, round($paid - $total, 2));
        $applied = min($paid, $total);

        if ($paid <= 0) {
            $status = 'Unpaid';
        } elseif ($paid < $total) {
            $status = 'Partial';
        } else {
            $status = 'Paid';
        }

        return [
            'total' => $total,
            'paid' => $paid,
            'due' => $due,
            'change' => $change,
            'applied' => $applied,
            'status' => $status,
        ];
    }

    public function partialAllowed(?string $paymentMethod = null, ?string $saleStatus = null): bool
    {
        if (Config::boolean('pos.payments.allow_partial', false)) {
            return true;
        }

        $creditMethods = Config::array('pos.payments.credit_methods', ['Store Credit']);
        if ($paymentMethod !== null && in_array($paymentMethod, $creditMethods, true)) {
            return true;
        }

        return $saleStatus === 'Pending';
    }
}
