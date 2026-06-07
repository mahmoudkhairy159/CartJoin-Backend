<?php

namespace Modules\Tenant\App\Enums;

enum ContractTypeEnum: int
{
    case FIXED_ROUTE = 1; // Fixed Route
    case FIXED_DESTINATION = 2; // Fixed Destination
    case DYNAMIC_ROUTE = 3; // Dynamic Route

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
     * Check if a value is a valid ContractTypeEnum value.
     */
    public static function isValidValue(string $value): bool
    {
        return in_array($value, self::getValues(), true);
    }

    /**
     * Check if a name is a valid ContractTypeEnum name.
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
            self::FIXED_ROUTE => 'Fixed Route',
            self::FIXED_DESTINATION => 'Fixed Destination',
            self::DYNAMIC_ROUTE => 'Dynamic Route',
        };
    }

    /**
     * Get all available types (values).
     */
    public static function getAvailableTypes(): array
    {
        return self::getValues();
    }
}
