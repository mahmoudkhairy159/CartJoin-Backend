<?php

namespace Modules\Notification\App\Enums;

enum NotificationTarget: int
{
    case ALL_RIDERS = 1;
    case ALL_DRIVERS = 2;
    case ALL_TENANT_ADMINS = 3;
    case SPECIFIC_RIDERS = 4;
    case SPECIFIC_DRIVERS = 5;
    case SPECIFIC_TENANT_ADMINS = 6;
    case ALL_ADMINS = 7;
    case SPECIFIC_ADMINS = 8;

    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }

    public function label(): string
    {
        return match ($this) {
            self::ALL_RIDERS => 'All Riders',
            self::ALL_DRIVERS => 'All Drivers',
            self::ALL_TENANT_ADMINS => 'All Tenant Admins',
            self::SPECIFIC_RIDERS => 'Specific Riders',
            self::SPECIFIC_DRIVERS => 'Specific Drivers',
            self::SPECIFIC_TENANT_ADMINS => 'Specific Tenant Admins',
            self::ALL_ADMINS => 'All Admins',
            self::SPECIFIC_ADMINS => 'Specific Admins',
        };
    }
}
