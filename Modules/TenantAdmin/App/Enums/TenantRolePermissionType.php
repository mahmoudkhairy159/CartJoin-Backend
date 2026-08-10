<?php

declare(strict_types=1);

namespace Modules\TenantAdmin\App\Enums;

enum TenantRolePermissionType: int
{
    case ALL = 1;
    case CUSTOM = 2;

    public function label(): string
    {
        return match ($this) {
            self::ALL => 'all',
            self::CUSTOM => 'custom',
        };
    }

    public static function fromLabel(string $label): ?self
    {
        return match ($label) {
            'all' => self::ALL,
            'custom' => self::CUSTOM,
            default => null,
        };
    }

    public static function getValues(): array
    {
        return array_map(fn ($case) => $case->value, self::cases());
    }

    public static function getNames(): array
    {
        return array_map(fn ($case) => $case->name, self::cases());
    }

    public static function toArray(): array
    {
        return array_combine(
            array_map(fn ($case) => $case->name, self::cases()),
            array_map(fn ($case) => $case->value, self::cases())
        );
    }

    public static function isValidValue(int $value): bool
    {
        return in_array($value, self::getValues(), true);
    }

    public static function isValidName(string $name): bool
    {
        return in_array($name, self::getNames(), true);
    }
}
