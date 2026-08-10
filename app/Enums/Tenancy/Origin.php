<?php

declare(strict_types=1);

namespace App\Enums\Tenancy;

enum Origin: int
{
    case AUTH_CLAIM = 1;
    case APPROVED_WORKSPACE = 2;
    case STOREFRONT_ADDRESS = 3;
    case EXPLICIT_ADMIN_ACT_AS = 4;
    case UNIT_OF_WORK = 5;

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
            self::AUTH_CLAIM => 'Authenticated Claim',
            self::APPROVED_WORKSPACE => 'Approved Workspace',
            self::STOREFRONT_ADDRESS => 'Storefront Address',
            self::EXPLICIT_ADMIN_ACT_AS => 'Explicit Admin Act As',
            self::UNIT_OF_WORK => 'Unit of Work',
        };
    }
}
