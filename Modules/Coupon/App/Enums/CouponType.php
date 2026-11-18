<?php

declare(strict_types=1);

namespace Modules\Coupon\App\Enums;

/** Wire and domain names. CouponTypeCode maps these names to numeric storage. */
enum CouponType: string
{
    case PERCENTAGE = 'percentage';
    case FIXED = 'fixed';
    case FREE_SHIPPING = 'free_shipping';

    public function label(): string
    {
        return match ($this) {
            self::PERCENTAGE => __('coupon::app.coupons.type.percentage'),
            self::FIXED => __('coupon::app.coupons.type.fixed'),
            self::FREE_SHIPPING => __('coupon::app.coupons.type.free_shipping'),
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

    public static function isValidValue(int|string $value): bool
    {
        return in_array((string) $value, self::getValues(), true);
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
        return array_map(fn ($case) => $case->label(), self::cases());
    }
}
