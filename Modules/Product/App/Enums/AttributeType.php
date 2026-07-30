<?php

declare(strict_types=1);

namespace Modules\Product\App\Enums;

enum AttributeType: int
{
    case SELECT = 1;
    case TEXT = 2;
    case COLOR = 3;
    case BOOLEAN = 4;

    public function label(): string
    {
        return match ($this) {
            self::SELECT => __('product::app.attributes.type.select'),
            self::TEXT => __('product::app.attributes.type.text'),
            self::COLOR => __('product::app.attributes.type.color'),
            self::BOOLEAN => __('product::app.attributes.type.boolean'),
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
     * Check if a value is a valid AttributeType value.
     */
    public static function isValidValue(int|string $value): bool
    {
        return in_array((int) $value, self::getValues(), true);
    }

    /**
     * Check if a name is a valid AttributeType name.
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
