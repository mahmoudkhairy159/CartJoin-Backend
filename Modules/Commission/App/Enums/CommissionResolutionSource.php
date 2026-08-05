<?php

declare(strict_types=1);

namespace Modules\Commission\App\Enums;

/**
 * Which tier of the resolution chain won. Stored verbatim as a short string
 * because the value is surfaced in audit output and API responses where a
 * magic integer would be hostile (research.md R9).
 */
enum CommissionResolutionSource: string
{
    case PRODUCT_RULE = 'product_rule';
    case CATEGORY_RULE = 'category_rule';
    case VENDOR_RULE = 'vendor_rule';
    case TENANT_RULE = 'tenant_rule';
    case VENDOR_CONTRACT = 'vendor_contract';
    case PLATFORM_DEFAULT = 'platform_default';
    case CONFIG_DEFAULT = 'config_default';

    public function label(): string
    {
        return match ($this) {
            self::PRODUCT_RULE => __('commission::app.resolution-source.product-rule'),
            self::CATEGORY_RULE => __('commission::app.resolution-source.category-rule'),
            self::VENDOR_RULE => __('commission::app.resolution-source.vendor-rule'),
            self::TENANT_RULE => __('commission::app.resolution-source.tenant-rule'),
            self::VENDOR_CONTRACT => __('commission::app.resolution-source.vendor-contract'),
            self::PLATFORM_DEFAULT => __('commission::app.resolution-source.platform-default'),
            self::CONFIG_DEFAULT => __('commission::app.resolution-source.config-default'),
        };
    }

    public static function getValues(): array
    {
        return array_column(self::cases(), 'value');
    }

    public static function getNames(): array
    {
        return array_column(self::cases(), 'name');
    }

    public static function toArray(): array
    {
        return array_combine(
            array_column(self::cases(), 'name'),
            array_column(self::cases(), 'value'),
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
}
