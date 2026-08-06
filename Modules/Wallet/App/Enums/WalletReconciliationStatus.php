<?php

declare(strict_types=1);

namespace Modules\Wallet\App\Enums;

enum WalletReconciliationStatus: int
{
    case OPEN = 1;
    case INVESTIGATING = 2;
    case RESOLVED = 3;
    case DISMISSED = 4;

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
        return str($this->name)->replace('_', ' ')->title()->toString();
    }

    public function isTerminal(): bool
    {
        return in_array($this, [self::RESOLVED, self::DISMISSED], true);
    }

    public function isBlocking(): bool
    {
        return in_array($this, [self::OPEN, self::INVESTIGATING], true);
    }
}
