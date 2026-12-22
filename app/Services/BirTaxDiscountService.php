<?php

namespace App\Services;

use InvalidArgumentException;

/**
 * Pure BIR tax and statutory discount calculator.
 *
 * All internal money math uses integer centavos and bcmath. Money values in
 * the returned arrays are fixed two-decimal strings so callers can persist
 * them directly without float drift.
 *
 * `promo_discount` is an absolute peso discount for the line (not a rate).
 */
class BirTaxDiscountService
{
    public const VAT_RATE = '1.12';
    public const SC_PWD_RATE = '0.20';
    public const BNPC_RATE = '0.05';
    public const DEFAULT_BNPC_WEEKLY_CAP_CENTS = 12500;

    /**
     * Calculate a receipt from line items.
     *
     * @param  array<int, array<string, mixed>>  $lines
     * @param  string  $storeTaxMode  `vat` or `non_vat`
     * @param  string|array<int, string>|null  $discountType  `sc`, `pwd`, `sc_pwd`, or an array containing both
     * @param  int|float|string|null  $remainingWeeklyBnpcCap  remaining weekly BNPC booklet cap in pesos
     * @return array<string, mixed>
     */
    public function calculate(
        array $lines,
        string $storeTaxMode = 'vat',
        string|array|null $discountType = 'none',
        int|float|string|null $remainingWeeklyBnpcCap = null
    ): array {
        $mode = $this->normalizeStoreTaxMode($storeTaxMode);
        $normalizedDiscountType = $this->normalizeDiscountType($discountType);
        $remainingCapCents = $this->resolveBnpcCapCents($remainingWeeklyBnpcCap);

        $lineResults = [];
        $totals = [
            'gross_total' => 0,
            'vatable_sales' => 0,
            'vat_exempt_sales' => 0,
            'zero_rated_sales' => 0,
            'vat_amount' => 0,
            'discount_amount' => 0,
            'net_payable' => 0,
            'bnpc_discount_used' => 0,
        ];

        foreach (array_values($lines) as $index => $line) {
            if (!is_array($line)) {
                throw new InvalidArgumentException('Each line item must be an array.');
            }

            $result = $this->buildLine(
                $line,
                $mode,
                $normalizedDiscountType,
                $remainingCapCents,
                $index
            );

            $remainingCapCents = $result['remaining_cap_cents'];
            $lineResult = $result['line'];
            $lineResults[] = $lineResult;

            $totals['gross_total'] += $this->decimalToCents($lineResult['line_gross']);
            $totals['vatable_sales'] += $this->decimalToCents($lineResult['vatable_sales']);
            $totals['vat_exempt_sales'] += $this->decimalToCents($lineResult['vat_exempt_sales']);
            $totals['zero_rated_sales'] += $this->decimalToCents($lineResult['zero_rated_sales']);
            $totals['vat_amount'] += $this->decimalToCents($lineResult['vat_amount']);
            $totals['discount_amount'] += $this->decimalToCents($lineResult['discount_amount']);
            $totals['net_payable'] += $this->decimalToCents($lineResult['net_payable']);
            $totals['bnpc_discount_used'] += $this->decimalToCents($lineResult['bnpc_discount_used']);
        }

        return [
            'store_tax_mode' => $mode,
            'discount_type' => $normalizedDiscountType,
            'lines' => $lineResults,
            'gross_total' => $this->centsToDecimal($totals['gross_total']),
            'vatable_sales' => $this->centsToDecimal($totals['vatable_sales']),
            'vat_exempt_sales' => $this->centsToDecimal($totals['vat_exempt_sales']),
            'zero_rated_sales' => $this->centsToDecimal($totals['zero_rated_sales']),
            'vat_amount' => $this->centsToDecimal($totals['vat_amount']),
            'discount_amount' => $this->centsToDecimal($totals['discount_amount']),
            'net_payable' => $this->centsToDecimal($totals['net_payable']),
            'bnpc_discount_used' => $this->centsToDecimal($totals['bnpc_discount_used']),
            'remaining_bnpc_cap' => $this->centsToDecimal($remainingCapCents),
        ];
    }

    /**
     * Calculate one line item.
     *
     * @param  array<string, mixed>  $line
     * @return array<string, mixed>
     */
    public function calculateLine(
        array $line,
        string $storeTaxMode = 'vat',
        string|array|null $discountType = 'none',
        int|float|string|null $remainingWeeklyBnpcCap = null
    ): array {
        $mode = $this->normalizeStoreTaxMode($storeTaxMode);
        $normalizedDiscountType = $this->normalizeDiscountType($discountType);
        $remainingCapCents = $this->resolveBnpcCapCents($remainingWeeklyBnpcCap);

        return $this->buildLine($line, $mode, $normalizedDiscountType, $remainingCapCents, 0)['line'];
    }

    /**
     * @param  array<string, mixed>  $line
     * @return array{line: array<string, mixed>, remaining_cap_cents: int}
     */
    private function buildLine(
        array $line,
        string $storeTaxMode,
        string $discountType,
        int $remainingCapCents,
        int $index
    ): array {
        $unit = strtolower(trim((string) ($line['unit'] ?? 'pc')));
        if (!in_array($unit, ['pc', 'pack', 'case', 'kg'], true)) {
            throw new InvalidArgumentException('Unsupported unit: ' . $unit);
        }

        $taxClass = strtolower(trim((string) ($line['tax_class'] ?? 'vatable')));
        if (!in_array($taxClass, ['vatable', 'vat_exempt', 'zero_rated'], true)) {
            throw new InvalidArgumentException('Unsupported tax class: ' . $taxClass);
        }

        if (!array_key_exists('quantity', $line) || $line['quantity'] === null || $line['quantity'] === '') {
            throw new InvalidArgumentException('Line quantity is required.');
        }

        $quantity = $this->roundHalfUp(
            $this->nonNegativeDecimal($line['quantity'], 'quantity'),
            4
        );

        if (bccomp($quantity, '0', 4) <= 0) {
            throw new InvalidArgumentException('Line quantity must be greater than zero.');
        }

        if ($unit !== 'kg' && bccomp($quantity, bcadd($quantity, '0', 0), 4) !== 0) {
            throw new InvalidArgumentException('Fractional quantities are only supported for kg.');
        }

        $unitPrice = $this->nonNegativeDecimal($line['unit_price'] ?? 0, 'unit_price');
        $lineGrossCents = $this->decimalToCents(bcmul($unitPrice, $quantity, 10));

        $isBasicNecessity = (bool) ($line['is_basic_necessity'] ?? false);
        $is20PctEligible = (bool) ($line['is_20pct_sc_pwd_eligible'] ?? false);

        $promoCents = 0;
        if (array_key_exists('promo_discount', $line) && $line['promo_discount'] !== null && $line['promo_discount'] !== '') {
            $promoCents = min(
                $lineGrossCents,
                $this->decimalToCents($this->nonNegativeDecimal($line['promo_discount'], 'promo_discount'))
            );
        }

        $effectiveDiscountType = $discountType;
        if (
            array_key_exists('discount_type', $line)
            && $line['discount_type'] !== null
            && $line['discount_type'] !== ''
            && $line['discount_type'] !== []
        ) {
            $effectiveDiscountType = $this->normalizeDiscountType($line['discount_type']);
        }

        $statutoryAllowed = $effectiveDiscountType !== 'none';
        $regularBuckets = $this->regularTaxBuckets($lineGrossCents, $taxClass, $storeTaxMode);

        $promoOption = null;
        if ($promoCents > 0) {
            $promoOption = [
                'vatable_cents' => $regularBuckets['vatable_cents'],
                'vat_exempt_cents' => $regularBuckets['vat_exempt_cents'],
                'zero_rated_cents' => $regularBuckets['zero_rated_cents'],
                'vat_cents' => $regularBuckets['vat_cents'],
                'discount_cents' => $promoCents,
                'net_cents' => $lineGrossCents - $promoCents,
                'source' => 'promo',
                'bnpc_used_cents' => 0,
                'remaining_cap_cents' => $remainingCapCents,
            ];
        }

        $bestOption = $promoOption;

        if ($statutoryAllowed && $is20PctEligible) {
            $statutoryOption = $this->statutory20Option($lineGrossCents, $taxClass, $storeTaxMode, $remainingCapCents);

            if ($bestOption === null || $statutoryOption['net_cents'] <= $bestOption['net_cents']) {
                $bestOption = $statutoryOption;
            }
        } elseif ($statutoryAllowed && $isBasicNecessity) {
            $bnpcRawCents = $this->percentageCents($lineGrossCents, self::BNPC_RATE);
            $bnpcAppliedCents = min($bnpcRawCents, $remainingCapCents);

            if ($bnpcAppliedCents > 0) {
                $bnpcOption = [
                    'vatable_cents' => $regularBuckets['vatable_cents'],
                    'vat_exempt_cents' => $regularBuckets['vat_exempt_cents'],
                    'zero_rated_cents' => $regularBuckets['zero_rated_cents'],
                    'vat_cents' => $regularBuckets['vat_cents'],
                    'discount_cents' => $bnpcAppliedCents,
                    'net_cents' => $lineGrossCents - $bnpcAppliedCents,
                    'source' => 'bnpc_5pct',
                    'bnpc_used_cents' => $bnpcAppliedCents,
                    'remaining_cap_cents' => $remainingCapCents - $bnpcAppliedCents,
                ];

                if ($bestOption === null || $bnpcOption['net_cents'] <= $bestOption['net_cents']) {
                    $bestOption = $bnpcOption;
                }
            }
        }

        if ($bestOption === null) {
            $bestOption = [
                'vatable_cents' => $regularBuckets['vatable_cents'],
                'vat_exempt_cents' => $regularBuckets['vat_exempt_cents'],
                'zero_rated_cents' => $regularBuckets['zero_rated_cents'],
                'vat_cents' => $regularBuckets['vat_cents'],
                'discount_cents' => 0,
                'net_cents' => $lineGrossCents,
                'source' => 'none',
                'bnpc_used_cents' => 0,
                'remaining_cap_cents' => $remainingCapCents,
            ];
        }

        $lineResult = [
            'index' => $index,
            'unit' => $unit,
            'quantity' => $quantity,
            'unit_price' => $this->centsToDecimal($this->decimalToCents($unitPrice)),
            'tax_class' => $taxClass,
            'is_basic_necessity' => $isBasicNecessity,
            'is_20pct_sc_pwd_eligible' => $is20PctEligible,
            'discount_type' => $effectiveDiscountType,
            'promo_discount' => $this->centsToDecimal($promoCents),
            'line_gross' => $this->centsToDecimal($lineGrossCents),
            'vatable_sales' => $this->centsToDecimal($bestOption['vatable_cents']),
            'vat_exempt_sales' => $this->centsToDecimal($bestOption['vat_exempt_cents']),
            'zero_rated_sales' => $this->centsToDecimal($bestOption['zero_rated_cents']),
            'vat_amount' => $this->centsToDecimal($bestOption['vat_cents']),
            'discount_amount' => $this->centsToDecimal($bestOption['discount_cents']),
            'discount_source' => $bestOption['source'],
            'net_payable' => $this->centsToDecimal($bestOption['net_cents']),
            'bnpc_discount_used' => $this->centsToDecimal($bestOption['bnpc_used_cents']),
            'remaining_bnpc_cap' => $this->centsToDecimal($bestOption['remaining_cap_cents']),
        ];

        return [
            'line' => $lineResult,
            'remaining_cap_cents' => $bestOption['remaining_cap_cents'],
        ];
    }

    /**
     * @return array{vatable_cents: int, vat_exempt_cents: int, zero_rated_cents: int, vat_cents: int}
     */
    private function regularTaxBuckets(int $grossCents, string $taxClass, string $storeTaxMode): array
    {
        $vatableCents = 0;
        $vatExemptCents = 0;
        $zeroRatedCents = 0;
        $vatCents = 0;

        if ($taxClass === 'vat_exempt') {
            $vatExemptCents = $grossCents;
        } elseif ($taxClass === 'zero_rated') {
            $zeroRatedCents = $grossCents;
        } elseif ($storeTaxMode === 'vat') {
            $vatableCents = $this->vatExclusiveCents($grossCents);
            $vatCents = $grossCents - $vatableCents;
        } else {
            $vatableCents = $grossCents;
        }

        return [
            'vatable_cents' => $vatableCents,
            'vat_exempt_cents' => $vatExemptCents,
            'zero_rated_cents' => $zeroRatedCents,
            'vat_cents' => $vatCents,
        ];
    }

    /**
     * @return array{vatable_cents: int, vat_exempt_cents: int, zero_rated_cents: int, vat_cents: int, discount_cents: int, net_cents: int, source: string, bnpc_used_cents: int, remaining_cap_cents: int}
     */
    private function statutory20Option(int $grossCents, string $taxClass, string $storeTaxMode, int $remainingCapCents): array
    {
        $baseCents = ($storeTaxMode === 'vat' && $taxClass === 'vatable')
            ? $this->vatExclusiveCents($grossCents)
            : $grossCents;

        $discountCents = $this->percentageCents($baseCents, self::SC_PWD_RATE);

        $vatableCents = 0;
        $vatExemptCents = 0;
        $zeroRatedCents = 0;

        if ($taxClass === 'zero_rated') {
            $zeroRatedCents = $baseCents;
        } else {
            $vatExemptCents = $baseCents;
        }

        return [
            'vatable_cents' => $vatableCents,
            'vat_exempt_cents' => $vatExemptCents,
            'zero_rated_cents' => $zeroRatedCents,
            'vat_cents' => 0,
            'discount_cents' => $discountCents,
            'net_cents' => $baseCents - $discountCents,
            'source' => 'statutory_20pct',
            'bnpc_used_cents' => 0,
            'remaining_cap_cents' => $remainingCapCents,
        ];
    }

    private function vatExclusiveCents(int $grossCents): int
    {
        return $this->decimalToCents(
            bcdiv($this->centsToDecimal($grossCents), self::VAT_RATE, 10)
        );
    }

    private function percentageCents(int $baseCents, string $rate): int
    {
        return $this->decimalToCents(
            bcmul($this->centsToDecimal($baseCents), $rate, 10)
        );
    }

    private function resolveBnpcCapCents(int|float|string|null $value): int
    {
        if ($value === null || $value === '') {
            return self::DEFAULT_BNPC_WEEKLY_CAP_CENTS;
        }

        $decimal = $this->decimalString($value);
        if (bccomp($decimal, '0', 10) <= 0) {
            return 0;
        }

        return min(self::DEFAULT_BNPC_WEEKLY_CAP_CENTS, $this->decimalToCents($decimal));
    }

    private function normalizeStoreTaxMode(string $storeTaxMode): string
    {
        $normalized = str_replace(['-', ' '], '_', strtolower(trim($storeTaxMode)));

        if (in_array($normalized, ['non_vat', 'nonvat', 'non_vat_store'], true)) {
            return 'non_vat';
        }

        if (in_array($normalized, ['vat', 'vat_store', 'vat_registered'], true)) {
            return 'vat';
        }

        throw new InvalidArgumentException('Unsupported store tax mode: ' . $storeTaxMode);
    }

    /**
     * A dual-status SC and PWD customer gets one statutory discount, never two.
     *
     * @param  string|array<int, string>|null  $discountType
     */
    private function normalizeDiscountType(string|array|null $discountType): string
    {
        if ($discountType === null) {
            return 'none';
        }

        $tokens = is_array($discountType)
            ? $discountType
            : preg_split('/[^a-z]+/', strtolower($discountType), -1, PREG_SPLIT_NO_EMPTY);

        $hasSc = false;
        $hasPwd = false;
        $hasBoth = false;

        foreach ($tokens as $token) {
            if (!is_string($token)) {
                continue;
            }

            $token = strtolower(trim($token));
            if (in_array($token, ['sc', 'senior'], true)) {
                $hasSc = true;
            } elseif ($token === 'pwd') {
                $hasPwd = true;
            } elseif ($token === 'both') {
                $hasBoth = true;
            }
        }

        if ($hasBoth || ($hasSc && $hasPwd)) {
            return 'sc_pwd';
        }

        if ($hasSc) {
            return 'sc';
        }

        if ($hasPwd) {
            return 'pwd';
        }

        return 'none';
    }

    private function nonNegativeDecimal(mixed $value, string $field): string
    {
        $decimal = $this->decimalString($value);

        if (bccomp($decimal, '0', 10) < 0) {
            throw new InvalidArgumentException($field . ' must not be negative.');
        }

        return $decimal;
    }

    private function decimalString(mixed $value): string
    {
        if (is_int($value)) {
            $decimal = (string) $value;
        } elseif (is_float($value)) {
            if (!is_finite($value)) {
                throw new InvalidArgumentException('Numeric value must be finite.');
            }

            $decimal = rtrim(rtrim(number_format($value, 8, '.', ''), '0'), '.');
        } elseif (is_string($value)) {
            $decimal = trim(str_replace(',', '', $value));
        } else {
            throw new InvalidArgumentException('Numeric value is required.');
        }

        if ($decimal === '') {
            $decimal = '0';
        }

        if (str_starts_with($decimal, '+')) {
            $decimal = substr($decimal, 1);
        }

        if (!preg_match('/^-?(?:\d+(?:\.\d+)?|\.\d+)$/', $decimal)) {
            throw new InvalidArgumentException('Invalid numeric value: ' . $decimal);
        }

        if (str_starts_with($decimal, '.')) {
            $decimal = '0' . $decimal;
        } elseif (str_starts_with($decimal, '-.')) {
            $decimal = '-0' . substr($decimal, 1);
        }

        return $decimal;
    }

    private function roundHalfUp(string $value, int $scale): string
    {
        $half = $scale === 0 ? '0.5' : '0.' . str_repeat('0', $scale) . '5';

        return bcadd($value, $half, $scale);
    }

    private function decimalToCents(string $value): int
    {
        return (int) bcadd(bcmul($value, '100', 10), '0.5', 0);
    }

    private function centsToDecimal(int $cents): string
    {
        $sign = $cents < 0 ? '-' : '';
        $absolute = abs($cents);

        return $sign . intdiv($absolute, 100) . '.' . str_pad((string) ($absolute % 100), 2, '0', STR_PAD_LEFT);
    }
}
