<?php

namespace Modules\Tenant\App\Enums;

/**
 * TenantTypeEnum
 *
 * Classifies a tenant by its **business model / commerce category**.
 *
 * Note: this is distinct from `tenant_settings.marketplace_mode`
 * (single_vendor | multi_vendor), which controls *whether* a tenant hosts
 * third-party vendors. `type` describes *what kind* of business the tenant is.
 */
enum TenantTypeEnum: int
{
    /** Standard retail storefront selling physical goods directly to consumers. */
    case RETAILER = 1;

    /** Business-to-business bulk / wholesale trade. */
    case WHOLESALER = 2;

    /** Brand or manufacturer selling its own products (D2C). */
    case MANUFACTURER = 3;

    /** Storefront that fulfills orders through third-party suppliers, holding no inventory. */
    case DROPSHIPPER = 4;

    /** Sells services, appointments, or bookings rather than physical goods. */
    case SERVICE_PROVIDER = 5;

    /** Operates under a franchise brand network (corporate-owned + franchised outlets). */
    case FRANCHISE = 6;

    /**
     * Get all enum values as an array.
     *
     * @return array
     */
    public static function getValues(): array
    {
        return array_column(self::cases(), 'value');
    }

    /**
     * Get all enum names as an array.
     *
     * @return array
     */
    public static function getNames(): array
    {
        return array_column(self::cases(), 'name');
    }

    /**
     * Get all enum cases as [name => value] pairs.
     *
     * @return array
     */
    public static function toArray(): array
    {
        return array_combine(
            array_column(self::cases(), 'name'),
            array_column(self::cases(), 'value')
        );
    }

    /**
     * Check if a value is a valid TenantTypeEnum value.
     *
     * @param int|string $value
     * @return bool
     */
    public static function isValidValue(int|string $value): bool
    {
        return in_array((int) $value, self::getValues(), true);
    }

    /**
     * Check if a name is a valid TenantTypeEnum name.
     *
     * @param string $name
     * @return bool
     */
    public static function isValidName(string $name): bool
    {
        return in_array($name, self::getNames(), true);
    }

    /**
     * Get a human-readable label for the tenant type.
     *
     * @return string
     */
    public function label(): string
    {
        return match ($this) {
            self::RETAILER => 'Retailer',
            self::WHOLESALER => 'Wholesaler',
            self::MANUFACTURER => 'Manufacturer',
            self::DROPSHIPPER => 'Dropshipper',
            self::SERVICE_PROVIDER => 'Service Provider',
            self::FRANCHISE => 'Franchise',
        };
    }

    /**
     * Get all available tenant types (values).
     *
     * @return array
     */
    public static function getAvailableTypes(): array
    {
        return self::getValues();
    }

    /**
     * Default tenant type used when none is specified (matches the DB column default).
     */
    public static function default(): self
    {
        return self::RETAILER;
    }
}
