<?php

declare(strict_types=1);

namespace Modules\Cart\App\Enums;

enum CartRecoveryStatus: int
{
    case PENDING = 1;
    case ACCEPTED_TEST = 2;
    case SUPPRESSED = 3;
    case ATTENTION = 4;
    case EXPIRED = 5;
    case RETRY = 6;

    public function label(): string
    {
        return strtolower($this->name);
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

    public static function isValidValue(int $value): bool
    {
        return in_array($value, self::getValues(), true);
    }

    public static function isValidName(string $name): bool
    {
        return in_array($name, self::getNames(), true);
    }
}
