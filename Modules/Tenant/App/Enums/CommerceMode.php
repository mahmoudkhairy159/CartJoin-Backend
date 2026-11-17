<?php

declare(strict_types=1);

namespace Modules\Tenant\App\Enums;

enum CommerceMode: int
{
    case STORE = 1;
    case MARKETPLACE = 2;

    public function label(): string
    {
        return $this === self::STORE ? 'Store' : 'Marketplace';
    }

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

    public static function isValidValue(int|string $value): bool
    {
        return is_numeric($value) && in_array((int) $value, self::getValues(), true);
    }

    public static function isValidName(string $name): bool
    {
        return in_array($name, self::getNames(), true);
    }
}
