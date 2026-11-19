<?php

declare(strict_types=1);

namespace Modules\PriceList\App\Enums;

enum PriceListAudience: int
{
    case TENANT_WIDE = 1;
    case CUSTOMER_GROUP = 2;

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
        return array_combine(self::getNames(), self::getValues());
    }

    public static function isValidValue(int|string $value): bool
    {
        return in_array((string) $value, array_map('strval', self::getValues()), true);
    }

    public static function isValidName(string $name): bool
    {
        return in_array($name, self::getNames(), true);
    }

    public function label(): string
    {
        return match ($this) {
            self::TENANT_WIDE => __('pricelist::app.price-lists.audience-tenant-wide'),
            self::CUSTOMER_GROUP => __('pricelist::app.price-lists.audience-customer-group'),
        };
    }
}
