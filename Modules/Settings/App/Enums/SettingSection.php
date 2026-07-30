<?php

declare(strict_types=1);

namespace Modules\Settings\App\Enums;

/**
 * Grouping section for a platform setting, used to organise the admin
 * settings UI. Mirrors CoreConfig's SECTION_TYPE_* constants in intent, but
 * with sections meaningful to this module's own key space (Core's sections —
 * general/contacts/mobile/terms — stay owned by Core).
 */
enum SettingSection: string
{
    case TENANT_DEFAULTS = 'tenant_defaults';
    case PAYMENTS = 'payments';
    case LIMITS = 'limits';

    /**
     * @return array<int, string>
     */
    public static function getValues(): array
    {
        return array_column(self::cases(), 'value');
    }

    /**
     * @return array<int, string>
     */
    public static function getNames(): array
    {
        return array_column(self::cases(), 'name');
    }

    /**
     * @return array<string, string>
     */
    public static function toArray(): array
    {
        return array_combine(self::getNames(), self::getValues());
    }

    public static function isValidValue(string $value): bool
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
            self::TENANT_DEFAULTS => 'Tenant Defaults',
            self::PAYMENTS => 'Payments',
            self::LIMITS => 'Limits',
        };
    }
}
