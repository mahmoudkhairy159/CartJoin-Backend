<?php

declare(strict_types=1);

namespace Modules\Product\App\Enums;

enum ProductStatus: int
{
    case DRAFT = 1;
    case ACTIVE = 2;
    case INACTIVE = 3;
    case ARCHIVED = 4;
    case UNDER_REVIEW = 5;

    public function label(): string
    {
        return match ($this) {
            self::DRAFT => __('product::app.products.status.draft'),
            self::ACTIVE => __('product::app.products.status.active'),
            self::INACTIVE => __('product::app.products.status.inactive'),
            self::ARCHIVED => __('product::app.products.status.archived'),
            self::UNDER_REVIEW => __('product::app.products.status.under_review'),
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
     * Check if a value is a valid ProductStatus value.
     */
    public static function isValidValue(int|string $value): bool
    {
        return in_array((int) $value, self::getValues(), true);
    }

    /**
     * Check if a name is a valid ProductStatus name.
     */
    public static function isValidName(string $name): bool
    {
        return in_array($name, self::getNames(), true);
    }

    /**
     * Get all available status values.
     */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }

    /**
     * Get all status labels.
     */
    public static function labels(): array
    {
        return array_map(fn ($case) => $case->label(), self::cases());
    }
}
