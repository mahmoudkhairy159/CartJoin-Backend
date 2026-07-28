<?php

declare(strict_types=1);

namespace Modules\User\App\Enums;

enum UserAddressType: int
{
    case HOME = 1;
    case WORK = 2;
    case OTHER = 3;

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
     * Check if a value is a valid UserAddressType value.
     */
    public static function isValidValue(int $value): bool
    {
        return in_array($value, self::getValues(), true);
    }

    /**
     * Check if a name is a valid UserAddressType name.
     */
    public static function isValidName(string $name): bool
    {
        return in_array($name, self::getNames(), true);
    }

    /**
     * Get a human-readable label.
     */
    public function label(): string
    {
        return match ($this) {
            self::HOME => 'Home',
            self::WORK => 'Work',
            self::OTHER => 'Other',
        };
    }

    /**
     * Get all available address types (values).
     */
    public static function getAvailableTypes(): array
    {
        return self::getValues();
    }
}
