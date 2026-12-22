<?php

namespace App\Services\Payments;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class PaymentLedgerService
{
    public function store(string $parentClass, int $parentId, string $paymentClass, array $attributes, string $foreignKey, string $amountField = 'amount'): Model
    {
        return DB::transaction(function () use ($parentClass, $parentId, $paymentClass, $attributes, $foreignKey, $amountField) {
            $parent = $parentClass::whereKey($parentId)->lockForUpdate()->firstOrFail();
            $amountCents = $this->toCents($attributes[$amountField]);

            if ($amountCents <= 0) {
                throw ValidationException::withMessages([$amountField => 'The amount must be greater than zero.']);
            }

            $totalCents = $this->rawTotalCents($parent);
            $paidCents = $this->activePaymentCents((new $paymentClass)->getTable(), $foreignKey, (int) $parent->getKey());
            $newPaidCents = $paidCents + $amountCents;

            if ($newPaidCents > $totalCents) {
                throw ValidationException::withMessages([
                    $amountField => 'The amount must not be greater than the remaining balance of ' . number_format(max(0, $totalCents - $paidCents) / 100, 2, '.', ''),
                ]);
            }

            $attributes[$foreignKey] = $parent->getKey();
            $attributes[$amountField] = $amountCents / 100;
            $payment = $paymentClass::create($attributes);

            $this->syncParent($parent, $newPaidCents, $totalCents);

            return $payment;
        });
    }

    public function update(string $parentClass, Model $payment, int $parentId, array $attributes, string $foreignKey, string $amountField = 'amount'): Model
    {
        return DB::transaction(function () use ($parentClass, $payment, $parentId, $attributes, $foreignKey, $amountField) {
            $parent = $parentClass::whereKey($parentId)->lockForUpdate()->firstOrFail();
            $payment = $payment->newQuery()->whereKey($payment->getKey())->lockForUpdate()->firstOrFail();

            if ((int) $payment->getAttribute($foreignKey) !== $parentId) {
                throw ValidationException::withMessages([
                    $foreignKey => 'The selected parent record does not match this payment.',
                ]);
            }

            $amountCents = $this->toCents($attributes[$amountField]);

            if ($amountCents <= 0) {
                throw ValidationException::withMessages([$amountField => 'The amount must be greater than zero.']);
            }

            $oldCents = (int) $payment->getRawOriginal($amountField);
            $totalCents = $this->rawTotalCents($parent);
            $paidCents = $this->activePaymentCents($payment->getTable(), $foreignKey, $parentId);
            $basePaidCents = max(0, $paidCents - $oldCents);
            $newPaidCents = $basePaidCents + $amountCents;

            if ($newPaidCents > $totalCents) {
                throw ValidationException::withMessages([
                    $amountField => 'The amount must not be greater than the remaining balance of ' . number_format(max(0, $totalCents - $basePaidCents) / 100, 2, '.', ''),
                ]);
            }

            $attributes[$foreignKey] = $parentId;
            $attributes[$amountField] = $amountCents / 100;
            $payment->update($attributes);

            $this->syncParent($parent, $newPaidCents, $totalCents);

            return $payment;
        });
    }

    public function destroy(string $parentClass, Model $payment, string $foreignKey, string $amountField = 'amount'): void
    {
        DB::transaction(function () use ($parentClass, $payment, $foreignKey, $amountField) {
            $parentId = (int) $payment->getAttribute($foreignKey);
            $parent = $parentClass::whereKey($parentId)->lockForUpdate()->firstOrFail();
            $payment = $payment->newQuery()->whereKey($payment->getKey())->lockForUpdate()->firstOrFail();

            if ((int) $payment->getAttribute($foreignKey) !== $parentId) {
                throw ValidationException::withMessages([
                    $foreignKey => 'The selected parent record does not match this payment.',
                ]);
            }

            $oldCents = (int) $payment->getRawOriginal($amountField);
            $totalCents = $this->rawTotalCents($parent);
            $paidCents = $this->activePaymentCents($payment->getTable(), $foreignKey, $parentId);
            $newPaidCents = max(0, $paidCents - $oldCents);

            $payment->delete();
            $this->syncParent($parent, $newPaidCents, $totalCents);
        });
    }

    public function reconcileSingle(Model $parent, string $paymentClass, string $foreignKey, int $amountCents, string $date, string $paymentMethod): void
    {
        $rows = $amountCents > 0
            ? [['amount_cents' => $amountCents, 'payment_method' => $paymentMethod]]
            : [];

        $this->reconcile($parent, $paymentClass, $foreignKey, $rows, $date);
    }

    /**
     * Replace the active payment rows for a parent record with the target ledger.
     *
     * @param array<int, array{amount_cents:int, payment_method:string, date?:string, reference?:string}> $rows
     */
    public function reconcile(Model $parent, string $paymentClass, string $foreignKey, array $rows, string $date): void
    {
        DB::transaction(function () use ($parent, $paymentClass, $foreignKey, $rows, $date) {
            $lockedParent = $parent->newQuery()->whereKey($parent->getKey())->lockForUpdate()->firstOrFail();

            $existingPayments = $paymentClass::query()
                ->where($foreignKey, $lockedParent->getKey())
                ->lockForUpdate()
                ->get();

            foreach ($existingPayments as $payment) {
                $payment->delete();
            }

            foreach ($rows as $row) {
                $amountCents = (int) ($row['amount_cents'] ?? 0);

                if ($amountCents <= 0) {
                    continue;
                }

                $paymentClass::create([
                    'date' => $row['date'] ?? $date,
                    'reference' => $row['reference'] ?? ('INV/' . $lockedParent->reference),
                    'amount' => $amountCents / 100,
                    $foreignKey => $lockedParent->getKey(),
                    'payment_method' => $row['payment_method'],
                ]);
            }
        });
    }

    private function rawTotalCents(Model $parent): int
    {
        return (int) DB::table($parent->getTable())
            ->where('id', $parent->getKey())
            ->value('total_amount');
    }

    private function activePaymentCents(string $paymentTable, string $foreignKey, int $parentId): int
    {
        return (int) DB::table($paymentTable)
            ->where($foreignKey, $parentId)
            ->whereNull('deleted_at')
            ->sum('amount');
    }

    private function syncParent(Model $parent, int $paidCents, int $totalCents): void
    {
        $dueCents = max(0, $totalCents - $paidCents);

        if ($paidCents <= 0) {
            $status = 'Unpaid';
        } elseif ($paidCents < $totalCents) {
            $status = 'Partial';
        } else {
            $status = 'Paid';
        }

        $attributes = [
            'paid_amount' => $paidCents,
            'due_amount' => $dueCents,
            'payment_status' => $status,
        ];

        if (array_key_exists('change_amount', $parent->getAttributes())) {
            $attributes['change_amount'] = max(0, $paidCents - $totalCents);
        }

        $parent->update($attributes);
    }

    private function toCents(float|int|string|null $value): int
    {
        return (int) round(((float) $value) * 100, 0, PHP_ROUND_HALF_UP);
    }
}
