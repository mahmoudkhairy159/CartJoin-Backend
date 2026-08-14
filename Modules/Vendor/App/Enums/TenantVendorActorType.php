<?php

declare(strict_types=1);

namespace Modules\Vendor\App\Enums;

/**
 * Disambiguates which actor table a `tenant_vendors`/`tenant_vendor_transitions`
 * numeric actor ID belongs to (DATA-003). Platform admins (`admins` table) and
 * tenant admins (`tenant_admins` table) can both transition an association and
 * can share the same numeric primary key, so the raw ID alone is ambiguous.
 */
enum TenantVendorActorType: int
{
    case PLATFORM_ADMIN = 1;
    case TENANT_ADMIN = 2;
    case SYSTEM = 3;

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
        return in_array($value, self::getValues(), true);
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
            self::SYSTEM => 'System',
        };
    }

    public function toArray(): array
    {
        return [
            'value' => $this->value,
            'name' => $this->name,
            'label' => $this->label(),
        ];
    }
}
