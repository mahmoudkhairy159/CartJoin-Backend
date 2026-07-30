<?php

declare(strict_types=1);

namespace Modules\Pricing\App\Enums;

/**
 * Price tier type for a product_prices row.
 *
 * Stored as an unsigned TINYINT (not a string enum) per the project's standing
 * enum rule — see Modules/ContactMessage/App/Enums/ContactMessageStatus.php
 * for the canonical pattern.
 */
enum ProductPriceType: int
{
    case REGULAR = 1;
    case WHOLESALE = 2;
    case MEMBER = 3;

    public function label(): string
    {
        return match ($this) {
            self::REGULAR => __('pricing::app.product-price.type.regular'),
            self::WHOLESALE => __('pricing::app.product-price.type.wholesale'),
            self::MEMBER => __('pricing::app.product-price.type.member'),
        };
    }

    /**
     * @return int[]
     */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }

    /**
     * @return string[]
     */
    public static function labels(): array
    {
        return array_map(fn (self $case) => $case->label(), self::cases());
    }

    // ---------------------------------------------------------------------
    // Standard project-wide enum helper set, matching
    // Modules\Tenant\App\Enums\TenantTypeEnum (036-pricing-audit REQ-036-005).
    //
    // Added alongside — never replacing — values()/labels() above, which the
    // Store/Update FormRequests on both surfaces call via
    // implode(',', ProductPriceType::values()) and which ProductPriceTypeTest
    // asserts on directly.
    // ---------------------------------------------------------------------

    /**
     * Get all enum values as an array.
     *
     * @return int[]
     */
    public static function getValues(): array
    {
        return array_column(self::cases(), 'value');
    }

    /**
     * Get all enum names as an array.
     *
     * @return string[]
     */
    public static function getNames(): array
    {
        return array_column(self::cases(), 'name');
    }

    /**
     * Get all enum cases as [name => value] pairs.
     *
     * @return array<string, int>
     */
    public static function toArray(): array
    {
        return array_combine(
            array_column(self::cases(), 'name'),
            array_column(self::cases(), 'value')
        );
    }

    /**
     * Check if a value is a valid ProductPriceType value.
     */
    public static function isValidValue(int|string $value): bool
    {
        return in_array((int) $value, self::getValues(), true);
    }

    /**
     * Check if a name is a valid ProductPriceType name.
     */
    public static function isValidName(string $name): bool
    {
        return in_array($name, self::getNames(), true);
    }
}
