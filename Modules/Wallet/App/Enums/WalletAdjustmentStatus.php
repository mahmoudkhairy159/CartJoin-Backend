<?php

declare(strict_types=1);

namespace Modules\Wallet\App\Enums;

enum WalletAdjustmentStatus: int
{
    case PENDING = 1;
    case APPROVED = 2;
    case POSTED = 3;
    case REJECTED = 4;
    case EXPIRED = 5;
    case FAILED = 6;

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
        return in_array($this, [self::POSTED, self::REJECTED, self::EXPIRED, self::FAILED], true);
    }

    public function isDecided(): bool
    {
        return in_array($this, [self::APPROVED, self::POSTED, self::REJECTED], true);
    }
}
