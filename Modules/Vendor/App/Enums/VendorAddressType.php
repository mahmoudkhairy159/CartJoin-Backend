<?php

namespace Modules\Vendor\App\Enums;

/**
 * Address type for a vendor's physical locations.
 *
 * Mirrors the `vendor_addresses.type` enum column
 * (legal / warehouse / office / returns).
 */
enum VendorAddressType: string
{
    case LEGAL = 'legal';
    case WAREHOUSE = 'warehouse';
    case OFFICE = 'office';
    case RETURNS = 'returns';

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
     * Check if a value is a valid VendorAddressType value.
     */
    public static function isValidValue(string $value): bool
    {
        return in_array($value, self::getValues(), true);
    }

    /**
     * Check if a name is a valid VendorAddressType name.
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
            self::LEGAL => 'Legal',
            self::WAREHOUSE => 'Warehouse',
            self::OFFICE => 'Office',
            self::RETURNS => 'Returns',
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
