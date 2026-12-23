<?php

namespace App\Services;

use App\Models\EJournalLog;
use Illuminate\Support\Facades\DB;
use Modules\Sale\Entities\Sale;
use Modules\SalesReturn\Entities\SaleReturn;
use Modules\Setting\Entities\Setting;
use RuntimeException;

class BirInvoiceNumberService
{
    private const SERIES_PREFIX = 'INV';
    private const SEQUENCE_PADDING = 6;

    /**
     * Assign a sequential BIR invoice number to a sale once.
     */
    public function assignForSale(Sale $sale, ?string $clientTempRef = null, ?int $terminalId = null): string
    {
        if ($this->hasInvoiceNumber($sale->invoice_number)) {
            return (string) $sale->invoice_number;
        }

        $clientTempRef = $this->normalizeClientTempRef($clientTempRef ?? $sale->client_temp_ref);

        $invoiceNumber = DB::transaction(function () use ($sale, $clientTempRef, $terminalId) {
            $lockedSale = Sale::withTrashed()
                ->whereKey($sale->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            if ($this->hasInvoiceNumber($lockedSale->invoice_number)) {
                return (string) $lockedSale->invoice_number;
            }

            $resolvedTerminalId = $terminalId ?? $lockedSale->terminal_id;
            $terminal = $this->lockTerminal($resolvedTerminalId);

            if ($terminal && $resolvedTerminalId === null) {
                $resolvedTerminalId = (int) $terminal->id;
            }

            if ($clientTempRef !== null) {
                $existing = Sale::withTrashed()
                    ->where('client_temp_ref', $clientTempRef)
                    ->whereNotNull('invoice_number')
                    ->where('id', '!=', $lockedSale->getKey())
                    ->lockForUpdate()
                    ->first();

                if ($existing) {
                    return (string) $existing->invoice_number;
                }
            }

            $sequence = $this->nextSequence($terminal, $resolvedTerminalId);
            $invoiceNumber = $this->formatInvoiceNumber($terminal, $sequence);

            $attempts = 0;
            while (Sale::withTrashed()->where('invoice_number', $invoiceNumber)->exists()) {
                $sequence++;
                $invoiceNumber = $this->formatInvoiceNumber($terminal, $sequence);

                if (++$attempts > 10000) {
                    throw new RuntimeException('Could not generate a unique BIR invoice number.');
                }
            }

            $this->persistSequence($terminal, $sequence);

            $attributes = ['invoice_number' => $invoiceNumber];

            if ($clientTempRef !== null) {
                $attributes['client_temp_ref'] = $clientTempRef;
            }

            if ($resolvedTerminalId !== null) {
                $attributes['terminal_id'] = $resolvedTerminalId;
            }

            $lockedSale->forceFill($attributes)->save();

            $salePayload = [
                'sale_id' => $lockedSale->id,
                'reference' => $lockedSale->reference,
                'client_temp_ref' => $clientTempRef,
                'invoice_number' => $invoiceNumber,
                'sequence' => $sequence,
                'terminal_id' => $resolvedTerminalId,
                'terminal_code' => $terminal?->terminal_code,
            ];

            if ($lockedSale->payment_channel !== null) {
                $salePayload['payment_channel'] = $lockedSale->payment_channel;
            }

            if ($lockedSale->payment_reference_no !== null) {
                $salePayload['payment_reference_no'] = $lockedSale->payment_reference_no;
            }

            EJournalLog::create([
                'terminal_id' => $resolvedTerminalId,
                'event_type' => 'sale',
                'reference_type' => Sale::class,
                'reference_id' => $lockedSale->id,
                'payload_json' => $salePayload,
                'user_id' => auth()->id() ?? $lockedSale->created_by,
            ]);

            return $invoiceNumber;
        });

        if ($sale->exists) {
            $sale->refresh();
        }

        return $invoiceNumber;
    }

    /**
     * Mark a sale as voided without removing or reusing its invoice number.
     */
    public function recordVoidAudit(Sale $sale, string $reason, ?int $userId = null): void
    {
        $actorId = $userId ?? auth()->id();

        DB::transaction(function () use ($sale, $reason, $actorId) {
            $lockedSale = Sale::withTrashed()
                ->whereKey($sale->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            $previousStatus = $lockedSale->status;

            $lockedSale->forceFill([
                'status' => 'Void',
                'payment_status' => 'Void',
                'voided_at' => $lockedSale->voided_at ?? now(),
                'voided_by' => $lockedSale->voided_by ?? $actorId,
                'void_reason' => $reason,
            ])->save();

            EJournalLog::create([
                'terminal_id' => $lockedSale->terminal_id,
                'event_type' => 'void',
                'reference_type' => Sale::class,
                'reference_id' => $lockedSale->id,
                'payload_json' => [
                    'sale_id' => $lockedSale->id,
                    'reference' => $lockedSale->reference,
                    'invoice_number' => $lockedSale->invoice_number,
                    'reason' => $reason,
                    'previous_status' => $previousStatus,
                    'status' => 'Void',
                    'voided_by' => $actorId,
                ],
                'user_id' => $actorId,
            ]);
        });

        if ($sale->exists) {
            $sale->refresh();
        }
    }

    /**
     * Record a sale return in the e-journal against the original invoice.
     */
    public function recordReturnAudit(SaleReturn $saleReturn): void
    {
        $sale = $saleReturn->sale_id
            ? Sale::withTrashed()->whereKey($saleReturn->sale_id)->first()
            : null;

        EJournalLog::create([
            'terminal_id' => $sale?->terminal_id,
            'event_type' => 'sale_return',
            'reference_type' => SaleReturn::class,
            'reference_id' => $saleReturn->id,
            'payload_json' => [
                'sale_return_id' => $saleReturn->id,
                'sale_id' => $saleReturn->sale_id,
                'reference' => $saleReturn->reference,
                'invoice_number' => $sale?->invoice_number,
                'total_amount' => (int) $saleReturn->getRawOriginal('total_amount'),
                'status' => $saleReturn->status,
                'return_condition' => $saleReturn->return_condition,
                'restock' => (bool) ($saleReturn->restock ?? true),
            ],
            'user_id' => auth()->id() ?? $saleReturn->created_by,
        ]);
    }

    private function lockTerminal(?int $terminalId): ?Setting
    {
        if ($terminalId !== null) {
            $terminal = Setting::whereKey($terminalId)->lockForUpdate()->first();
            if ($terminal) {
                return $terminal;
            }
        }

        $defaultTerminal = Setting::query()->orderBy('id')->lockForUpdate()->first();

        if ($terminalId === null) {
            return $defaultTerminal;
        }

        return null;
    }

    private function nextSequence(?Setting $terminal, ?int $terminalId): int
    {
        if ($terminal) {
            return ((int) $terminal->invoice_sequence) + 1;
        }

        $max = 0;
        $invoiceNumbers = Sale::withTrashed()
            ->whereNotNull('invoice_number')
            ->when(
                $terminalId !== null,
                fn ($query) => $query->where('terminal_id', $terminalId),
                fn ($query) => $query->whereNull('terminal_id')
            )
            ->pluck('invoice_number');

        foreach ($invoiceNumbers as $invoiceNumber) {
            if (preg_match('/(\d+)$/', (string) $invoiceNumber, $matches)) {
                $max = max($max, (int) $matches[1]);
            }
        }

        return $max + 1;
    }

    private function persistSequence(?Setting $terminal, int $sequence): void
    {
        if (!$terminal) {
            return;
        }

        $terminal->forceFill(['invoice_sequence' => $sequence])->save();
    }

    private function formatInvoiceNumber(?Setting $terminal, int $sequence): string
    {
        $parts = [];
        $terminalCode = trim((string) ($terminal?->terminal_code ?? ''));

        if ($terminalCode !== '') {
            $parts[] = $terminalCode;
        }

        $parts[] = self::SERIES_PREFIX;
        $parts[] = str_pad((string) $sequence, self::SEQUENCE_PADDING, '0', STR_PAD_LEFT);

        return implode('-', $parts);
    }

    private function normalizeClientTempRef(?string $clientTempRef): ?string
    {
        $clientTempRef = trim((string) $clientTempRef);

        return $clientTempRef === '' ? null : $clientTempRef;
    }

    private function hasInvoiceNumber(?string $invoiceNumber): bool
    {
        return $invoiceNumber !== null && trim($invoiceNumber) !== '';
    }
}
