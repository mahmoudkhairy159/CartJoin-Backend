<?php

declare(strict_types=1);

namespace Modules\Product\App\Enums;

enum ProductType: int
{
    case SIMPLE = 1;
    case VARIABLE = 2;

    public function label(): string
    {
        return match ($this) {
            self::SIMPLE => __('product::app.products.type.simple'),
            self::VARIABLE => __('product::app.products.type.variable'),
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
     * Check if a value is a valid ProductType value.
     */
    public static function isValidValue(int|string $value): bool
    {
        return in_array((int) $value, self::getValues(), true);
    }

    /**
     * Check if a name is a valid ProductType name.
     */
    public static function isValidName(string $name): bool
    {
        return in_array($name, self::getNames(), true);
    }

    /**
     * Get all available type values.
     */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }

    /**
     * Get all type labels.
     */
    public static function labels(): array
    {
        return array_map(fn ($case) => $case->label(), self::cases());
    }
}
