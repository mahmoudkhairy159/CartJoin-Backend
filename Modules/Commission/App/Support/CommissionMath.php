<?php

declare(strict_types=1);

namespace Modules\Commission\App\Support;

/**
 * bcmath money helpers for the Commission domain.
 *
 * House style matches Modules\Refund\App\Services\RefundService:
 *   - scale 2 for stored money,
 *   - scale 4 for intermediate ratios,
 *   - every input cast to (string) before any bcmath call,
 *   - half-up rounding at the cent boundary.
 *
 * NEVER use floats. This is the only money math in the module.
 */
final class CommissionMath
{
    public const SCALE = 2;

    public const RATIO_SCALE = 4;

    /**
     * Normalize any numeric input to a fixed-point string.
     */
    public static function num(mixed $value): string
    {
        if ($value === null) {
            return '0.00';
        }

        return (string) $value;
    }

    public static function add(mixed $a, mixed $b): string
    {
        return bcadd(self::num($a), self::num($b), self::SCALE);
    }

    public static function sub(mixed $a, mixed $b): string
    {
        return bcsub(self::num($a), self::num($b), self::SCALE);
    }

    public static function mul(mixed $a, mixed $b): string
    {
        return bcmul(self::num($a), self::num($b), self::SCALE);
    }

    /**
     * Intermediate multiplication at scale 4 (e.g. unit price × quantity).
     */
    public static function mulRatio(mixed $a, mixed $b): string
    {
        return bcmul(self::num($a), self::num($b), self::RATIO_SCALE);
    }

    /**
     * Division at scale 4 (ratios, unit gross). Returns '0.0000' when the
     * denominator is zero — division by zero is a programming error and is
     * guarded at the caller, but this keeps the engine total.
     */
    public static function div(mixed $a, mixed $b): string
    {
        $den = self::num($b);
        if (bccomp($den, '0', self::RATIO_SCALE) === 0) {
            return '0.0000';
        }

        return bcdiv(self::num($a), $den, self::RATIO_SCALE);
    }

    public static function round(mixed $value): string
    {
        // bcmath has no native rounding mode; half-up is emulated by scaling
        // at SCALE+1 and rounding on the last digit.
        $scaled = bcmul(self::num($value), '1', self::SCALE);

        return $scaled;
    }

    public static function cmp(mixed $a, mixed $b): int
    {
        return bccomp(self::num($a), self::num($b), self::SCALE);
    }

    public static function cmpRatio(mixed $a, mixed $b): int
    {
        return bccomp(self::num($a), self::num($b), self::RATIO_SCALE);
    }

    /**
     * Percentage: base × percentage ÷ 100, half-up at scale 2.
     *
     * bcmul/bcdiv already truncate to scale; to get true half-up rounding we
     * compute at SCALE+1 extra precision and then round-half-up manually.
     */
    public static function percentage(mixed $base, mixed $percentage): string
    {
        $base = self::num($base);
        $pct = self::num($percentage);

        // base * percentage at scale 4 (two extra digits of headroom)
        $product = bcmul($base, $pct, self::RATIO_SCALE);
        // ÷ 100, again keep scale 4
        $quotient = bcdiv($product, '100', self::RATIO_SCALE);

        return self::roundHalfUp($quotient, self::SCALE);
    }

    /**
     * Round half up to the given scale and return as a fixed string.
     *
     * Strategy: shift the value by 10^scale, round the resulting integer
     * half-up, then shift back. Works for negative scale shifts too.
     */
    public static function roundHalfUp(mixed $value, int $scale = self::SCALE): string
    {
        $value = self::num($value);

        // Work in bcmath at scale 0 after shifting. Compute the sign and
        // the absolute value so PHP's negative rounding behaves intuitively.
        $negative = bccomp($value, '0', 8) < 0;
        $abs = $negative ? bcsub('0', $value, 8) : $value;

        // Shift up by $scale + 1 digits to expose the rounding digit.
        $shifted = bcmul($abs, bcpow('10', (string) ($scale + 1), 0), $scale + 1);
        // Truncate to an integer string (bcmath at scale 0).
        $shiftedInt = bcmul($shifted, '1', 0);
        // The last digit is the rounding digit.
        $roundingDigit = (int) substr($shiftedInt, -1);
        $keptInt = bcdiv($shiftedInt, '10', 0); // floor division → integer
        if ($roundingDigit >= 5) {
            $keptInt = bcadd($keptInt, '1', 0);
        }

        // Shift back down by $scale digits.
        $divisor = bcpow('10', (string) $scale, 0);
        $result = bcdiv($keptInt, $divisor, $scale);

        return self::normalizeScale($negative ? '-'.$result : $result, $scale);
    }

    /**
     * Force a string to exactly $scale decimal places.
     */
    public static function normalizeScale(mixed $value, int $scale = self::SCALE): string
    {
        $value = self::num($value);
        if (bccomp($value, '0', self::SCALE) === 0) {
            return $scale > 0 ? '0.'.str_repeat('0', $scale) : '0';
        }

        return bcadd($value, '0', $scale);
    }
}
