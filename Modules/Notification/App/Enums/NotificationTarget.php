<?php

namespace Modules\Notification\App\Enums;

enum NotificationTarget: int
{
    case ALL_CUSTOMERS = 1;
    case ALL_TENANT_ADMINS = 2;
    case SPECIFIC_CUSTOMERS = 3;
    case SPECIFIC_TENANT_ADMINS = 4;
    case ALL_ADMINS = 5;
    case SPECIFIC_ADMINS = 6;

    public static function values(): array
    {
        return array_column(self::cases(), 'value');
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
        };
    }
}
