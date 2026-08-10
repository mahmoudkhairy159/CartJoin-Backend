<?php

declare(strict_types=1);

namespace App\Enums\Tenancy;

enum Surface: int
{
    case PLATFORM_ADMIN = 1;
    case TENANT_ADMIN = 2;
    case VENDOR_ADMIN = 3;
    case CUSTOMER = 4;
    case STOREFRONT_PUBLIC = 5;
    case BACKGROUND_WORK = 6;
    case CONSOLE = 7;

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

    public static function isValidValue(int $value): bool
    {
        return self::tryFrom($value) !== null;
    }

    public static function isValidName(string $name): bool
    {
        return in_array($name, self::getNames(), true);
    }

    public function label(): string
    {
        return match ($this) {
            self::PLATFORM_ADMIN => 'Platform Admin',
            self::TENANT_ADMIN => 'Tenant Admin',
            self::VENDOR_ADMIN => 'Vendor Admin',
            self::CUSTOMER => 'Customer',
            self::STOREFRONT_PUBLIC => 'Storefront Public',
            self::BACKGROUND_WORK => 'Background Work',
            self::CONSOLE => 'Console',
        };
    }
}
