<?php

declare(strict_types=1);

namespace Modules\Wallet\App\Enums;

enum WalletAccountStatus: int
{
    case ACTIVE = 1;
    case FROZEN = 2;
    case CLOSING = 3;
    case CLOSED = 4;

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

    /** Whether the account can receive new credits (system/approved). */
    public function allowsCredits(): bool
    {
        return in_array($this, [self::ACTIVE, self::FROZEN, self::CLOSING], true);
    }

    /** Whether new holds/debits are blocked. */
    public function blocksNewOutgoing(): bool
    {
        return in_array($this, [self::FROZEN, self::CLOSING, self::CLOSED], true);
    }

    public function isTerminal(): bool
    {
        return $this === self::CLOSED;
    }
}
