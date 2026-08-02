<?php

declare(strict_types=1);

namespace Modules\Promotion\App\Enums;

/**
 * Promotion lifecycle status.
 *
 * Int-backed against the `promotions.status` unsignedTinyInteger column
 * (1=draft, 2=active, 3=ended, 4=cancelled) — mirrors FlashSaleStatus and
 * the project's dominant enum convention. Avoids the MySQL native-ENUM
 * pitfalls (e.g. boolean `true` resolving to index 1 instead of 'active').
 */
enum PromotionStatus: int
{
    case DRAFT = 1;
    case ACTIVE = 2;
    case ENDED = 3;
    case CANCELLED = 4;

    public function label(): string
    {
        return match ($this) {
            self::DRAFT => __('promotion::app.promotions.status.draft'),
            self::ACTIVE => __('promotion::app.promotions.status.active'),
            self::ENDED => __('promotion::app.promotions.status.ended'),
            self::CANCELLED => __('promotion::app.promotions.status.cancelled'),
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
            array_column(self::cases(), 'value'),
        );
    }

    /**
     * Check if a value is a valid PromotionStatus value.
     */
    public static function isValidValue(int|string $value): bool
    {
        return in_array((int) $value, self::getValues(), true);
    }

    /**
     * Check if a name is a valid PromotionStatus name.
     */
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
