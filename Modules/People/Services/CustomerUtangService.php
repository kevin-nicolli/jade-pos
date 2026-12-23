<?php

namespace Modules\People\Services;

use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Modules\People\Entities\Customer;

class CustomerUtangService
{
    /**
     * All-time open utang summary across every active customer.
     *
     * @return array{open_utang_cents: int, open_sales_count: int, customers_with_utang: int, customers_total: int}
     */
    public function summary(): array
    {
        $base = DB::table('sales')
            ->join('customers', 'customers.id', '=', 'sales.customer_id')
            ->whereNull('sales.deleted_at')
            ->whereNull('customers.deleted_at')
            ->whereNotNull('sales.customer_id')
            ->where('sales.status', 'Completed');

        $open = (clone $base)->where('sales.due_amount', '>', 0);

        return [
            'open_utang_cents' => (int) (clone $open)->sum('sales.due_amount'),
            'open_sales_count' => (int) (clone $open)->count(),
            'customers_with_utang' => (int) (clone $open)->distinct()->count('sales.customer_id'),
            'customers_total' => (int) Customer::query()->count(),
        ];
    }

    /**
     * Paginated customer list with all-time utang totals.
     */
    public function customerSummaries(string $search, string $status, int $perPage = 20): LengthAwarePaginator
    {
        $salesAgg = DB::table('sales')
            ->whereNull('deleted_at')
            ->whereNotNull('customer_id')
            ->where('status', 'Completed')
            ->groupBy('customer_id')
            ->selectRaw('customer_id, COUNT(*) as sale_count, SUM(CASE WHEN due_amount > 0 THEN 1 ELSE 0 END) as open_sales, SUM(total_amount) as charged_cents, SUM(paid_amount) as paid_cents, SUM(due_amount) as due_cents, MAX(date) as last_sale_date');

        $query = Customer::query()
            ->leftJoinSub($salesAgg, 'utang', fn ($join) => $join->on('utang.customer_id', '=', 'customers.id'))
            ->select([
                'customers.id',
                'customers.customer_name',
                'customers.business_name',
                'customers.customer_email',
                'customers.customer_phone',
                'customers.customer_type',
                'customers.credit_terms_days',
            ])
            ->selectRaw('COALESCE(utang.sale_count, 0) as utang_sale_count')
            ->selectRaw('COALESCE(utang.open_sales, 0) as utang_open_sales')
            ->selectRaw('COALESCE(utang.charged_cents, 0) as utang_charged_cents')
            ->selectRaw('COALESCE(utang.paid_cents, 0) as utang_paid_cents')
            ->selectRaw('COALESCE(utang.due_cents, 0) as utang_due_cents')
            ->selectRaw('utang.last_sale_date as utang_last_sale_date');

        $term = trim($search);
        if ($term !== '') {
            $like = '%' . $term . '%';
            $query->where(function ($inner) use ($like) {
                $inner->where('customers.customer_name', 'like', $like)
                    ->orWhere('customers.business_name', 'like', $like)
                    ->orWhere('customers.customer_email', 'like', $like)
                    ->orWhere('customers.customer_phone', 'like', $like);
            });
        }

        if ($status === 'open') {
            $query->whereRaw('COALESCE(utang.due_cents, 0) > 0');
        } elseif ($status === 'settled') {
            $query->whereRaw('COALESCE(utang.sale_count, 0) > 0')
                ->whereRaw('COALESCE(utang.due_cents, 0) <= 0');
        }

        return $query
            ->orderByRaw('COALESCE(utang.due_cents, 0) DESC')
            ->orderBy('customers.customer_name')
            ->paginate($perPage)
            ->withQueryString()
            ->through(fn (Customer $customer) => [
                'id' => (int) $customer->id,
                'customer_name' => (string) $customer->customer_name,
                'business_name' => $customer->business_name,
                'customer_email' => (string) $customer->customer_email,
                'customer_phone' => (string) $customer->customer_phone,
                'channel' => $customer->saleChannel(),
                'credit_terms_days' => $customer->credit_terms_days,
                'sale_count' => (int) $customer->utang_sale_count,
                'open_sales' => (int) $customer->utang_open_sales,
                'charged_cents' => (int) $customer->utang_charged_cents,
                'paid_cents' => (int) $customer->utang_paid_cents,
                'due_cents' => (int) $customer->utang_due_cents,
                'last_sale_date' => $customer->utang_last_sale_date,
            ]);
    }

    /**
     * Customer statement: running balance ledger, payment history, open sales.
     */
    public function statement(Customer $customer): array
    {
        $sales = DB::table('sales')
            ->where('customer_id', $customer->id)
            ->whereNull('deleted_at')
            ->where('status', 'Completed')
            ->orderBy('date')
            ->orderBy('id')
            ->get();

        $saleIds = $sales->pluck('id')->all();
        $payments = collect();
        $salesWithPaymentRows = [];

        if ($saleIds !== []) {
            $payments = DB::table('sale_payments')
                ->whereIn('sale_id', $saleIds)
                ->whereNull('deleted_at')
                ->orderBy('date')
                ->orderBy('id')
                ->get();

            // Legacy sales with any payment history (even soft-deleted rows) must not
            // get a synthetic payment on top of the real ledger.
            $salesWithPaymentRows = array_flip(
                DB::table('sale_payments')
                    ->whereIn('sale_id', $saleIds)
                    ->distinct()
                    ->pluck('sale_id')
                    ->map(fn ($id) => (int) $id)
                    ->all()
            );
        }

        $salesById = $sales->keyBy('id');
        $ledgerRows = [];
        $paymentHistory = [];

        foreach ($sales as $sale) {
            $ledgerRows[] = [
                'sort_date' => substr((string) $sale->date, 0, 10),
                'sort_type' => 0,
                'sort_id' => (int) $sale->id,
                'date' => $sale->date,
                'type' => 'Sale',
                'reference' => (string) $sale->reference,
                'details' => 'Utang sale',
                'note' => $sale->note,
                'charge_cents' => (int) $sale->total_amount,
                'payment_cents' => 0,
                'sale_id' => (int) $sale->id,
                'sale_reference' => (string) $sale->reference,
                'payment_id' => null,
                'payment_method' => null,
                'is_synthetic' => false,
            ];
        }

        foreach ($payments as $payment) {
            $sale = $salesById->get($payment->sale_id);
            $row = [
                'sort_date' => substr((string) $payment->date, 0, 10),
                'sort_type' => 1,
                'sort_id' => (int) $payment->id,
                'date' => $payment->date,
                'type' => 'Payment',
                'reference' => (string) ($payment->reference ?: ('PAY-' . $payment->id)),
                'details' => trim(($payment->payment_method ?: 'Payment') . ' · Sale ' . ($sale->reference ?? '')),
                'note' => $payment->note,
                'charge_cents' => 0,
                'payment_cents' => (int) $payment->amount,
                'sale_id' => (int) $payment->sale_id,
                'sale_reference' => $sale->reference ?? null,
                'payment_id' => (int) $payment->id,
                'payment_method' => $payment->payment_method,
                'is_synthetic' => false,
            ];
            $ledgerRows[] = $row;
            $paymentHistory[] = $row;
        }

        // Legacy sales recorded before sale_payments had rows still carry paid_amount.
        foreach ($sales as $sale) {
            $paidCents = (int) $sale->paid_amount;
            if ($paidCents <= 0 || isset($salesWithPaymentRows[(int) $sale->id])) {
                continue;
            }

            $row = [
                'sort_date' => substr((string) $sale->date, 0, 10),
                'sort_type' => 1,
                'sort_id' => (int) $sale->id,
                'date' => $sale->date,
                'type' => 'Payment',
                'reference' => (string) ($sale->payment_method ?: 'Payment'),
                'details' => 'Paid with sale · Sale ' . $sale->reference,
                'note' => null,
                'charge_cents' => 0,
                'payment_cents' => $paidCents,
                'sale_id' => (int) $sale->id,
                'sale_reference' => (string) $sale->reference,
                'payment_id' => null,
                'payment_method' => $sale->payment_method,
                'is_synthetic' => true,
            ];
            $ledgerRows[] = $row;
            $paymentHistory[] = $row;
        }

        usort($ledgerRows, static function (array $a, array $b): int {
            return [$a['sort_date'], $a['sort_type'], $a['sort_id']] <=> [$b['sort_date'], $b['sort_type'], $b['sort_id']];
        });

        $balanceCents = 0;
        foreach ($ledgerRows as &$row) {
            $balanceCents += $row['charge_cents'] - $row['payment_cents'];
            $row['balance_cents'] = $balanceCents;
        }
        unset($row);

        $chargedCents = (int) array_sum(array_column($ledgerRows, 'charge_cents'));
        $paidCents = (int) array_sum(array_column($ledgerRows, 'payment_cents'));
        $openSales = $sales
            ->filter(fn ($sale) => (int) $sale->due_amount > 0)
            ->values();

        $ledgerPaginator = $this->paginate(collect($ledgerRows), 'ledger_page');
        $paymentHistoryCollection = collect($paymentHistory)
            ->sortByDesc(fn (array $row) => sprintf('%s|%d|%010d', $row['sort_date'], $row['sort_type'], $row['sort_id']))
            ->values();
        $paymentsPaginator = $this->paginate($paymentHistoryCollection, 'payments_page');

        return [
            'summary' => [
                'balance_cents' => $balanceCents,
                'charged_cents' => $chargedCents,
                'paid_cents' => $paidCents,
                'open_sales_count' => $openSales->count(),
                'open_sales_due_cents' => (int) $openSales->sum('due_amount'),
                'sale_count' => $sales->count(),
            ],
            'openSales' => $openSales,
            'ledger' => $ledgerPaginator,
            'paymentHistory' => $paymentsPaginator,
        ];
    }

    private function paginate(Collection $rows, string $pageName, int $perPage = 25): LengthAwarePaginator
    {
        $page = max(1, (int) request()->query($pageName, 1));

        return new LengthAwarePaginator(
            $rows->forPage($page, $perPage)->values(),
            $rows->count(),
            $perPage,
            $page,
            [
                'path' => request()->url(),
                'pageName' => $pageName,
                'query' => request()->except($pageName),
            ]
        );
    }
}
