<?php

namespace App\Enums;

enum SaleChannel: string
{
    case B2C = 'b2c';
    case B2B = 'b2b';

    public function label(): string
    {
        return $this === self::B2B ? 'B2B' : 'B2C';
    }

    public function description(): string
    {
        return $this === self::B2B ? 'Wholesale' : 'Retail';
    }

    public function tone(): string
    {
        return $this === self::B2B ? 'violet' : 'emerald';
    }

    /**
     * @return array<int, string>
     */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }

    public static function normalize(mixed $value, self $fallback = self::B2C): self
    {
        if ($value instanceof self) {
            return $value;
        }

        $normalized = strtolower(trim((string) $value));

        return self::tryFrom($normalized) ?? $fallback;
    }

    public static function isValid(mixed $value): bool
    {
        if ($value instanceof self) {
            return true;
        }

        return in_array(strtolower(trim((string) $value)), self::values(), true);
    }
}
