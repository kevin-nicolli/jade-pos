<?php

namespace App\Http\Requests\Concerns;

use Closure;

trait NormalizesFormInput
{
    /**
     * Normalize pasted currency strings such as "₱1,234.56" or "1 234,56".
     * Invalid values are returned unchanged so the numeric rule reports a 422.
     */
    protected function normalizeMoney(mixed $value): mixed
    {
        if ($value === null) {
            return null;
        }
        if (is_int($value) || is_float($value)) {
            return $value;
        }
        if (!is_string($value)) {
            return $value;
        }

        $original = trim($value);
        if ($original === '') {
            return null;
        }

        $clean = preg_replace('/[\s\x{00A0}]+/u', '', $original) ?? $original;
        $clean = preg_replace('/^[₱$€£¥]+/u', '', $clean) ?? $clean;

        if (str_contains($clean, ',')) {
            if (str_contains($clean, '.')) {
                $clean = str_replace(',', '', $clean);
            } elseif (preg_match('/^[+-]?\d{1,3}(,\d{3})+$/', $clean)) {
                $clean = str_replace(',', '', $clean);
            } elseif (preg_match('/^[+-]?\d+,\d{1,2}$/', $clean)) {
                $clean = str_replace(',', '.', $clean);
            } else {
                $clean = str_replace(',', '', $clean);
            }
        }

        return is_numeric($clean) ? $clean : $original;
    }

    /**
     * Normalize a single optional/decimal field to null when blank.
     */
    protected function normalizeNullableNumber(mixed $value): mixed
    {
        if (is_string($value) && trim($value) === '') {
            return null;
        }

        return $this->normalizeMoney($value);
    }

    /**
     * @return array<string, mixed>
     */
    protected function normalizedMoneyFields(array $fields, ?array $input = null): array
    {
        $input ??= $this->all();
        $normalized = [];

        foreach ($fields as $field) {
            if (array_key_exists($field, $input)) {
                $normalized[$field] = $this->normalizeMoney($input[$field]);
            }
        }

        return $normalized;
    }

    /**
     * Trim a barcode/code without removing leading zeros.
     */
    protected function normalizeBarcode(mixed $value): mixed
    {
        if (!is_string($value)) {
            return $value;
        }

        return trim($value);
    }

    protected function normalizeNullableString(mixed $value): mixed
    {
        if (!is_string($value)) {
            return $value;
        }

        $trimmed = trim($value);

        return $trimmed === '' ? null : $trimmed;
    }

    /**
     * Normalize common Philippine formats (09xx, +63, 63, landline with separators)
     * to +63XXXXXXXXXX when recognized. Other short/landline values are trimmed,
     * never rejected solely because of a strict regex.
     */
    protected function normalizePhilippinePhone(mixed $value): mixed
    {
        if (!is_string($value)) {
            return $value;
        }

        $trimmed = trim($value);
        if ($trimmed === '') {
            return null;
        }

        $hasPlus = str_starts_with($trimmed, '+');
        $digits = preg_replace('/\D+/', '', $trimmed) ?? '';

        if ($digits === '') {
            return $trimmed;
        }

        if ($hasPlus && str_starts_with($digits, '63') && strlen($digits) >= 10) {
            return '+63' . substr($digits, 2);
        }

        if (!$hasPlus && strlen($digits) === 12 && str_starts_with($digits, '63')) {
            return '+63' . substr($digits, 2);
        }

        if (!$hasPlus && strlen($digits) === 11 && str_starts_with($digits, '0')) {
            return '+63' . substr($digits, 1);
        }

        if (!$hasPlus && strlen($digits) === 10 && str_starts_with($digits, '9')) {
            return '+63' . $digits;
        }

        if (!$hasPlus && in_array(strlen($digits), [10, 11], true) && str_starts_with($digits, '0') && !str_starts_with($digits, '09')) {
            // Landline such as 02 8123 4567 -> keep leading region digit after +63.
            return '+63' . ltrim($digits, '0');
        }

        return $trimmed;
    }

    protected function phoneValidationRule(): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail): void {
            if (!is_string($value) && !is_numeric($value)) {
                $fail('Enter a valid phone number.');
                return;
            }

            $string = trim((string) $value);
            if ($string === '') {
                $fail('Enter a valid phone number.');
                return;
            }

            if (!preg_match('/^\+?[0-9][0-9\s().-]{5,24}$/', $string)) {
                $fail('Enter a valid phone number.');
                return;
            }

            $digits = preg_replace('/\D+/', '', $string) ?? '';
            if (strlen($digits) < 7 || strlen($digits) > 15) {
                $fail('Enter a valid phone number.');
            }
        };
    }

    protected function toCents(float|int|string|null $value): int
    {
        return (int) round(((float) $value) * 100, 0, PHP_ROUND_HALF_UP);
    }
}
