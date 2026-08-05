<?php

declare(strict_types=1);

namespace Modules\Commission\App\Enums;

enum CommissionAdjustmentType: int
{
    case REFUND = 1;
    case RETURN = 2;
    case CORRECTION = 3;
    case GOODWILL = 4;
    case MANUAL = 5;

    public function label(): string
    {
        return match ($this) {
            self::REFUND => __('commission::app.adjustment-type.refund'),
            self::RETURN => __('commission::app.adjustment-type.return'),
            self::CORRECTION => __('commission::app.adjustment-type.correction'),
            self::GOODWILL => __('commission::app.adjustment-type.goodwill'),
            self::MANUAL => __('commission::app.adjustment-type.manual'),
        };
    }

    /**
     * Types that may only be written by the system (capture/reversal flow),
     * never by a manual API request.
     */
    public static function systemOnly(): array
    {
        return [self::REFUND->value, self::RETURN->value];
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
