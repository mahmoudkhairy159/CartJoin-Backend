<?php

declare(strict_types=1);

namespace Modules\Wallet\App\Support;

/**
 * Decimal-string money helper using bcmath only (scale 2).
 *
 * Wallet stores all money as canonical two-decimal strings in DECIMAL(10,2).
 * No binary floating-point is ever used in a calculation.
 */
final class Money
{
    public const SCALE = 2;

    private const ZERO = '0.00';

    /** Canonicalize an input amount to a two-decimal string. */
    public static function normalize(string $amount): string
    {
        return bcadd($amount, '0', self::SCALE);
    }

    public static function add(string $a, string $b): string
    {
        return bcadd($a, $b, self::SCALE);
    }

    public static function sub(string $a, string $b): string
    {
        return bcsub($a, $b, self::SCALE);
    }

    public static function zero(): string
    {
        return self::ZERO;
    }

    /** True when a <= b. */
    public static function lte(string $a, string $b): bool
    {
        return bccomp($a, $b, self::SCALE) <= 0;
    }

    /** True when a < b. */
    public static function lt(string $a, string $b): bool
    {
        return bccomp($a, $b, self::SCALE) < 0;
    }

    /** True when a >= b. */
    public static function gte(string $a, string $b): bool
    {
        return bccomp($a, $b, self::SCALE) >= 0;
    }

    /** True when a > b. */
    public static function gt(string $a, string $b): bool
    {
        return bccomp($a, $b, self::SCALE) > 0;
    }

    /** True when a == b. */
    public static function eq(string $a, string $b): bool
    {
        return bccomp($a, $b, self::SCALE) === 0;
    }

    /** True when a != b. */
    public static function ne(string $a, string $b): bool
    {
        return bccomp($a, $b, self::SCALE) !== 0;
    }

    /** Return the smaller of two amounts. */
    public static function min(string $a, string $b): string
    {
        return self::lte($a, $b) ? $a : $b;
    }

    /**
     * Validate that an input string is a positive two-decimal amount.
     * Rejects zero, negative, excessive precision, and non-numeric input.
     */
    public static function isValidPositiveAmount(mixed $value): bool
    {
        if (! is_string($value) && ! is_numeric($value)) {
            return false;
        }
        $string = (string) $value;
        if (! preg_match('/^0*\d{1,8}(\.\d{1,2})?$/D', $string)) {
            return false;
        }

        return self::gt(self::normalize($string), self::zero());
    }

    /**
     * Validate a non-negative two-decimal amount (allows zero).
     */
    public static function isValidAmount(mixed $value): bool
    {
        if (! is_string($value) && ! is_numeric($value)) {
            return false;
        }
        $string = (string) $value;

        return (bool) preg_match('/^0*\d{1,8}(\.\d{1,2})?$/D', $string);
    }
}
