<?php

declare(strict_types=1);

namespace Modules\Notification\App\Enums;

use Modules\Admin\App\Models\Admin;
use Modules\TenantAdmin\App\Models\TenantAdmin;
use Modules\User\App\Models\User;
use Modules\VendorAdmin\App\Models\VendorAdmin;

enum NotificationUserType: int
{
    case CUSTOMER = 1;
    case TENANT_ADMIN = 2;
    case ADMIN = 3;
    case VENDOR_ADMIN = 4;

    public static function getValues(): array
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

    public static function isValidName(string $name): bool
    {
        return in_array($name, self::getNames(), true);
    }

    /**
     * Human label for a raw backing value.
     *
     * Matches on tryFrom() rather than on the int directly — comparing an int
     * against enum cases never matches and the previous arm-less match threw
     * UnhandledMatchError for every input.
     */
    public static function label(int $value): string
    {
        return match (self::tryFrom($value)) {
            self::CUSTOMER => 'Customer',
            self::TENANT_ADMIN => 'Tenant Admin',
            self::ADMIN => 'Admin',
            self::VENDOR_ADMIN => 'Vendor Admin',
            default => 'Unknown',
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
        return match (self::tryFrom($value)) {
            self::CUSTOMER => User::class,
            self::TENANT_ADMIN => TenantAdmin::class,
            self::ADMIN => Admin::class,
            self::VENDOR_ADMIN => VendorAdmin::class,
            default => throw new \InvalidArgumentException("Invalid user type: {$value}"),
        };
    }

    /**
     * Reverse of getClass(): map a recipient model class back to its enum case.
     */
    public static function fromClass(?string $class): ?self
    {
        return match ($class) {
            User::class => self::CUSTOMER,
            TenantAdmin::class => self::TENANT_ADMIN,
            Admin::class => self::ADMIN,
            VendorAdmin::class => self::VENDOR_ADMIN,
            default => null,
        };
    }
}
