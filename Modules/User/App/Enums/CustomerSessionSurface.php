<?php

declare(strict_types=1);

namespace Modules\User\App\Enums;

enum CustomerSessionSurface: int
{
    case Storefront = 1;
    case Platform = 2;

    public function label(): string
    {
        return match ($this) {
            self::Storefront => 'storefront',
            self::Platform => 'platform',
        };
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
        return filter_var($value, FILTER_VALIDATE_INT) !== false && self::tryFrom((int) $value) !== null;
    }

    public static function isValidName(string $name): bool
    {
        return in_array($name, self::getNames(), true);
    }
}
