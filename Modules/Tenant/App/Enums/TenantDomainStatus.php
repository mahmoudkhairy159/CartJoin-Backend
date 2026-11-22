<?php

declare(strict_types=1);

namespace Modules\Tenant\App\Enums;

enum TenantDomainStatus: int
{
    case PENDING = 1;
    case VERIFIED = 2;
    case REVOKED = 3;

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
        return self::tryFrom($value) !== null;
    }

    public static function isValidName(string $name): bool
    {
        return in_array($name, self::getNames(), true);
    }
}
