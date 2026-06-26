<?php

namespace Modules\Notification\App\Enums;

use Modules\Admin\App\Models\Admin;
use Modules\TenantAdmin\App\Models\TenantAdmin;
use Modules\User\App\Models\User;

enum NotificationUserType: int
{
    case CUSTOMER = 1;
    case TENANT_ADMIN = 2;
    case ADMIN = 3;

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
            self::CUSTOMER => 'Customer',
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
            self::CUSTOMER->value => User::class,
            self::TENANT_ADMIN->value => TenantAdmin::class,
            self::ADMIN->value => Admin::class,
            default => throw new \InvalidArgumentException("Invalid user type: {$value}"),
        };
    }
}
