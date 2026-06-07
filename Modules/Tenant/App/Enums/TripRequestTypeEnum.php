<?php

namespace Modules\Tenant\App\Enums;

enum TripRequestTypeEnum: int
{
    case ROUTE = 1;

    case DYNAMIC = 2;

    case SPECIAL = 3;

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
     * Check if a value is a valid TripRequestTypeEnum value.
     */
    public static function isValidValue(int $value): bool
    {
        return in_array($value, self::getValues(), true);
    }

    /**
     * Check if a name is a valid TripRequestTypeEnum name.
     */
    public static function isValidName(string $name): bool
    {
        return in_array($name, self::getNames(), true);
    }

    /**
     * Get a human-readable label.
     */
    public function contractVehicleTypesRelation(): string
    {
        return match ($this) {
            self::ROUTE => 'transportationContractVehicleTypes',
            self::DYNAMIC => 'dynamicContractVehicleTypes',
            self::SPECIAL => 'specialContractVehicleTypes',
        };
    }

    public function label(): string
    {
        return match ($this) {
            self::ROUTE => 'Route',
            self::DYNAMIC => 'Dynamic',
            self::SPECIAL => 'Special',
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
