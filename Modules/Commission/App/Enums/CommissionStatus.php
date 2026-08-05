<?php

declare(strict_types=1);

namespace Modules\Commission\App\Enums;

/**
 * Lifecycle of an OrderItemCommission row.
 *
 *  pending ──(settlement window opens)──> available
 *         ──(markSettled)──> settled        [immutable]
 *         ──(cumulative reversal == amount)──> reversed
 */
enum CommissionStatus: int
{
    case PENDING = 1;
    case AVAILABLE = 2;
    case SETTLED = 3;
    case REVERSED = 4;

    public function label(): string
    {
        return match ($this) {
            self::PENDING => __('commission::app.commission-status.pending'),
            self::AVAILABLE => __('commission::app.commission-status.available'),
            self::SETTLED => __('commission::app.commission-status.settled'),
            self::REVERSED => __('commission::app.commission-status.reversed'),
        };
    }

    public static function getValues(): array
    {
        return array_column(self::cases(), 'value');
    }

    public static function getNames(): array
    {
        return array_column(self::cases(), 'name');
    }

    public static function toArray(): array
    {
        return array_combine(
            array_column(self::cases(), 'name'),
            array_column(self::cases(), 'value'),
        );
    }

    public static function isValidValue(int|string $value): bool
    {
        if (! is_numeric($value)) {
            return false;
        }

        return in_array((int) $value, self::getValues(), true);
    }

    public static function isValidName(string $name): bool
    {
        return in_array($name, self::getNames(), true);
    }

    public static function values(): array
    {
        return self::getValues();
    }

    public static function labels(): array
    {
        return array_map(fn (self $case) => $case->label(), self::cases());
    }
}
