<?php

declare(strict_types=1);

namespace Modules\SettlementPayout\App\Support;

/**
 * bcmath money helpers. Money is always carried as fixed-decimal strings at
 * the configured scale (2); never as floats (Constitution / no-float rule).
 */
final class SettlementMath
{
    public static function scale(): int
    {
        return (int) config('settlementpayout.rounding.scale', 2);
    }

    /**
     * Normalize a numeric string/value to the configured scale (2 decimals).
     */
    public static function normalizeScale(int|float|string $value): string
    {
        return bcadd((string) $value, '0', self::scale());
    }

    public static function add(string $a, string $b): string
    {
        return bcadd($a, $b, self::scale());
    }

    public static function sub(string $a, string $b): string
    {
        return bcsub($a, $b, self::scale());
    }

    public static function cmp(string $a, string $b): int
    {
        return bccomp($a, $b, self::scale());
    }

    public static function isNegative(string $value): bool
    {
        return self::cmp($value, '0') < 0;
    }

    public static function isZero(string $value): bool
    {
        return self::cmp($value, '0') === 0;
    }
}
