<?php

declare(strict_types=1);

namespace Modules\FlashSale\App\Enums;

enum FlashSaleStatus: int
{
    case DRAFT = 1;
    case ACTIVE = 2;
    case ENDED = 3;
    case CANCELLED = 4;

    public function label(): string
    {
        return match ($this) {
            self::DRAFT => __('flashsale::app.flash-sales.status.draft'),
            self::ACTIVE => __('flashsale::app.flash-sales.status.active'),
            self::ENDED => __('flashsale::app.flash-sales.status.ended'),
            self::CANCELLED => __('flashsale::app.flash-sales.status.cancelled'),
        };
    }

    /**
     * Get all enum values as an array.
     */
    public static function getValues(): array
    {
        return array_column(self::cases(), 'value');
    }

    /**
     * Get all enum names as an array.
     */
    public static function getNames(): array
    {
        return array_column(self::cases(), 'name');
    }

    /**
     * Get all enum cases as [name => value] pairs.
     */
    public static function toArray(): array
    {
        return array_combine(
            array_column(self::cases(), 'name'),
            array_column(self::cases(), 'value')
        );
    }

    /**
     * Check if a value is a valid FlashSaleStatus value.
     */
    public static function isValidValue(int|string $value): bool
    {
        return in_array((int) $value, self::getValues(), true);
    }

    /**
     * Check if a name is a valid FlashSaleStatus name.
     */
    public static function isValidName(string $name): bool
    {
        return in_array($name, self::getNames(), true);
    }

    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }

    public static function labels(): array
    {
        return array_map(fn ($case) => $case->label(), self::cases());
    }
}
