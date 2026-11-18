<?php

declare(strict_types=1);

namespace Modules\Notification\App\Enums;

enum NotificationTarget: int
{
    case ALL_CUSTOMERS = 1;
    case ALL_TENANT_ADMINS = 2;
    case SPECIFIC_CUSTOMERS = 3;
    case SPECIFIC_TENANT_ADMINS = 4;
    case ALL_ADMINS = 5;
    case SPECIFIC_ADMINS = 6;
    case ALL_VENDOR_ADMINS = 7;
    case SPECIFIC_VENDOR_ADMINS = 8;

    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }

    public static function getNames(): array
    {
        return array_column(self::cases(), 'name');
    }

    public static function isValidValue(int $value): bool
    {
        return self::tryFrom($value) !== null;
    }

    public static function toArray(): array
    {
        return array_combine(
            array_column(self::cases(), 'name'),
            array_column(self::cases(), 'value')
        );
    }

    public function label(): string
    {
        return match ($this) {
            self::ALL_CUSTOMERS => 'All Customers',
            self::ALL_TENANT_ADMINS => 'All Tenant Admins',
            self::SPECIFIC_CUSTOMERS => 'Specific Customers',
            self::SPECIFIC_TENANT_ADMINS => 'Specific Tenant Admins',
            self::ALL_ADMINS => 'All Admins',
            self::SPECIFIC_ADMINS => 'Specific Admins',
            self::ALL_VENDOR_ADMINS => 'All Vendor Admins',
            self::SPECIFIC_VENDOR_ADMINS => 'Specific Vendor Admins',
        };
    }
}
