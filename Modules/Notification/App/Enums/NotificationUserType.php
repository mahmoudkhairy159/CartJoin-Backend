<?php

namespace Modules\Notification\App\Enums;

use Modules\Admin\App\Models\Admin;
use Modules\Driver\App\Models\Driver;
use Modules\Tenant\App\Models\TenantAdmin;
use Modules\User\App\Models\User;

enum NotificationUserType: int
{
    case RIDER = 1;
    case DRIVER = 2;
    case TENANT_ADMIN = 3;
    case ADMIN = 4;

    public static function getValues(): array
    {
        return array_column(self::cases(), 'value');
    }

    public static function getNames(): array
    {
        return array_column(self::cases(), 'name');
    }

    public static function label(int $value): string
    {
        return match ($value) {
            self::RIDER => 'Rider',
            self::DRIVER => 'Driver',
            self::TENANT_ADMIN => 'Tenant Admin',
            self::ADMIN => 'Admin',
        };
    }

    public static function toArray(): array
    {
        return array_combine(
            array_column(self::cases(), 'name'),
            array_column(self::cases(), 'value')
        );
    }

    public static function getClass(int $value): string
    {
        return match ($value) {
            self::RIDER->value => User::class,
            self::DRIVER->value => Driver::class,
            self::TENANT_ADMIN->value => TenantAdmin::class,
            self::ADMIN->value => Admin::class,
            default => throw new \InvalidArgumentException("Invalid user type: {$value}"),
        };
    }
}
