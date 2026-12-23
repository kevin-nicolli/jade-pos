<?php

namespace App\Services;

use App\Models\EJournalLog;
use App\Models\ZReading;
use Carbon\Carbon;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Setting\Entities\Setting;

class BirZReadingService
{
    public const CHANNELS = ['cash', 'gcash', 'maya', 'qr_ph', 'card', 'credit'];

    public const EWALLET_CHANNELS = ['gcash', 'maya', 'qr_ph'];

    /**
     * Normalize an explicit channel, or map legacy payment_method values safely.
     */
    public function normalizeChannel(?string $paymentChannel, ?string $paymentMethod = null): string
    {
        $channel = strtolower(trim((string) $paymentChannel));
        $channel = str_replace(['-', ' '], '_', $channel);

        if ($channel === 'qrph') {
            $channel = 'qr_ph';
        }

        if (in_array($channel, self::CHANNELS, true)) {
            return $channel;
        }

        $method = strtolower(trim((string) $paymentMethod));

        return match (true) {
            str_contains($method, 'gcash') => 'gcash',
            str_contains($method, 'maya') => 'maya',
            str_contains($method, 'qr') => 'qr_ph',
            str_contains($method, 'card') => 'card',
            str_contains($method, 'credit') => 'credit',
            default => 'cash',
        };
    }

    /**
     * Build a non-persisted X-reading snapshot for a terminal and business date.
     */
    public function generateXReading(int|string|null $terminalId = null, ?string $date = null): array
    {
        [$terminalId, $date] = $this->resolveContext($terminalId, $date);

        $query = DB::table('sales')
            ->whereDate('date', $date)
            ->whereNull('deleted_at')
            ->where('status', '!=', 'Void')
            ->select([
                'id',
                'invoice_number',
                'terminal_id',
                'payment_method',
                'payment_channel',
                'total_amount',
                'tax_amount',
                'discount_amount',
            ])
            ->orderBy('id');

        if ($terminalId !== null) {
            $query->where('terminal_id', $terminalId);
        } else {
            $query->whereNull('terminal_id');
        }

        $rows = $query->get();
        $breakdownCents = array_fill_keys(self::CHANNELS, 0);
        $grossCents = 0;
        $discountCents = 0;
        $vatCents = 0;
        $begInvoiceNo = null;
        $endInvoiceNo = null;

        foreach ($rows as $row) {
            $grossCents += (int) $row->total_amount;
            $discountCents += (int) $row->discount_amount;
            $vatCents += (int) $row->tax_amount;

            $channel = $this->normalizeChannel($row->payment_channel ?? null, $row->payment_method ?? null);
            $breakdownCents[$channel] += (int) $row->total_amount;

            $invoice = trim((string) ($row->invoice_number ?? ''));
            if ($invoice !== '') {
                $begInvoiceNo ??= $invoice;
                $endInvoiceNo = $invoice;
            }
        }

        $tenderBreakdown = [];
        foreach (self::CHANNELS as $channel) {
            $tenderBreakdown[$channel] = $this->money($breakdownCents[$channel]);
        }

        $ewalletCents = 0;
        foreach (self::EWALLET_CHANNELS as $channel) {
            $ewalletCents += $breakdownCents[$channel];
        }

        return [
            'terminal_id' => $terminalId,
            'reading_date' => $date,
            'date' => $date,
            'beg_invoice_no' => $begInvoiceNo,
            'end_invoice_no' => $endInvoiceNo,
            'gross_sales' => $this->money($grossCents),
            'discounts_total' => $this->money($discountCents),
            'vat_amount' => $this->money($vatCents),
            'expected_cash' => $this->money($breakdownCents['cash']),
            'ewallet_expected_total' => $this->money($ewalletCents),
            'tender_breakdown' => $tenderBreakdown,
            'sale_count' => $rows->count(),
        ];
    }

    /**
     * Finalize a Z-reading and write its append-only e-journal snapshot.
     */
    public function closeZReading(
        int|string|null $terminalId = null,
        ?string $date = null,
        float $actualCash = 0.0,
        float $actualEwallet = 0.0,
        ?int $closedBy = null
    ): ZReading {
        [$terminalId, $date] = $this->resolveContext($terminalId, $date);

        return DB::transaction(function () use ($terminalId, $date, $actualCash, $actualEwallet, $closedBy) {
            $existing = ZReading::query()
                ->whereDate('reading_date', $date)
                ->when(
                    $terminalId !== null,
                    fn ($query) => $query->where('terminal_id', $terminalId),
                    fn ($query) => $query->whereNull('terminal_id')
                )
                ->lockForUpdate()
                ->first();

            if ($existing) {
                throw ValidationException::withMessages([
                    'date' => 'A Z-reading for this terminal and date already exists.',
                ]);
            }

            $reading = $this->generateXReading($terminalId, $date);
            $last = ZReading::query()->orderByDesc('z_counter')->lockForUpdate()->first();
            $zCounter = ((int) ($last?->z_counter ?? 0)) + 1;
            $previousGrandTotal = (float) ($last?->new_grand_total ?? 0);
            $newGrandTotal = round($previousGrandTotal + (float) $reading['gross_sales'], 2, PHP_ROUND_HALF_UP);
            $actualCash = round($actualCash, 2, PHP_ROUND_HALF_UP);
            $actualEwallet = round($actualEwallet, 2, PHP_ROUND_HALF_UP);
            $cashVariance = round($actualCash - (float) $reading['expected_cash'], 2, PHP_ROUND_HALF_UP);
            $ewalletVariance = round($actualEwallet - (float) $reading['ewallet_expected_total'], 2, PHP_ROUND_HALF_UP);
            $userId = $closedBy ?? auth()->id();

            try {
                $zReading = ZReading::create([
                    'z_counter' => $zCounter,
                    'terminal_id' => $terminalId,
                    'reading_date' => $date,
                    'beg_invoice_no' => $reading['beg_invoice_no'],
                    'end_invoice_no' => $reading['end_invoice_no'],
                    'gross_sales' => $reading['gross_sales'],
                    'discounts_total' => $reading['discounts_total'],
                    'vat_amount' => $reading['vat_amount'],
                    'prev_grand_total' => $previousGrandTotal,
                    'new_grand_total' => $newGrandTotal,
                    'expected_cash' => $reading['expected_cash'],
                    'actual_cash' => $actualCash,
                    'cash_variance' => $cashVariance,
                    'ewallet_expected_total' => $reading['ewallet_expected_total'],
                    'ewallet_actual_total' => $actualEwallet,
                    'ewallet_variance' => $ewalletVariance,
                    'tender_breakdown_json' => $reading['tender_breakdown'],
                    'closed_by' => $userId,
                ]);
            } catch (QueryException $exception) {
                if (in_array((string) $exception->getCode(), ['23000', '23505'], true)) {
                    throw ValidationException::withMessages([
                        'date' => 'A Z-reading for this terminal and date already exists.',
                    ]);
                }

                throw $exception;
            }

            $snapshot = [
                'z_reading_id' => $zReading->id,
                'z_counter' => $zCounter,
                'terminal_id' => $terminalId,
                'reading_date' => $date,
                'beg_invoice_no' => $reading['beg_invoice_no'],
                'end_invoice_no' => $reading['end_invoice_no'],
                'gross_sales' => $reading['gross_sales'],
                'discounts_total' => $reading['discounts_total'],
                'vat_amount' => $reading['vat_amount'],
                'prev_grand_total' => $previousGrandTotal,
                'new_grand_total' => $newGrandTotal,
                'expected_cash' => $reading['expected_cash'],
                'actual_cash' => $actualCash,
                'cash_variance' => $cashVariance,
                'ewallet_expected_total' => $reading['ewallet_expected_total'],
                'ewallet_actual_total' => $actualEwallet,
                'ewallet_variance' => $ewalletVariance,
                'tender_breakdown' => $reading['tender_breakdown'],
                'tender_breakdown_json' => $reading['tender_breakdown'],
            ];

            EJournalLog::create([
                'terminal_id' => $terminalId,
                'event_type' => 'z_read',
                'reference_type' => ZReading::class,
                'reference_id' => $zReading->id,
                'payload_json' => $snapshot,
                'user_id' => $userId,
            ]);

            return $zReading->refresh();
        });
    }

    /**
     * @return array{0: ?int, 1: string}
     */
    private function resolveContext(int|string|null $terminalId, ?string $date): array
    {
        if (is_string($terminalId) && preg_match('/^\d{4}-\d{2}-\d{2}/', $terminalId) === 1) {
            $firstArg = $terminalId;
            if ($date === null || is_numeric($date)) {
                $terminalId = ($date !== null && $date !== '') ? (int) $date : null;
                $date = $firstArg;
            }
        }

        $terminalId = $terminalId !== null && $terminalId !== ''
            ? (int) $terminalId
            : Setting::query()->orderBy('id')->value('id');

        $terminalId = $terminalId !== null ? (int) $terminalId : null;
        $date = $date
            ? Carbon::parse($date)->format('Y-m-d')
            : now()->format('Y-m-d');

        return [$terminalId, $date];
    }

    private function money(int $cents): float
    {
        return round($cents / 100, 2, PHP_ROUND_HALF_UP);
    }
}
