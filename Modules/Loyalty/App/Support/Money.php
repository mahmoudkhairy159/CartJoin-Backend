<?php

declare(strict_types=1);

namespace Modules\Loyalty\App\Support;

/**
 * Converts the platform's DECIMAL(10,2) external money boundary to the
 * integer-minor-unit representation used by Loyalty financial records.
 */
final class Money
{
    private const SCALE = 2;

    private const FACTOR = '100';

    public static function toMinor(string $amount): int
    {
        $normalized = bcadd($amount, '0', self::SCALE);

        return (int) bcmul($normalized, self::FACTOR, 0);
    }

    public static function fromMinor(int $amount): string
    {
        return bcdiv((string) $amount, self::FACTOR, self::SCALE);
    }
}
