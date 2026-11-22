<?php

declare(strict_types=1);

namespace Modules\Storefront\App\Enums;

enum StorefrontPublicationScope: int
{
    case BASELINE = 1;
    case DESIGN = 2;
    case HOME = 3;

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
        return array_combine(self::getValues(), self::getNames());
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
        return strtolower($this->name);
    }
}
