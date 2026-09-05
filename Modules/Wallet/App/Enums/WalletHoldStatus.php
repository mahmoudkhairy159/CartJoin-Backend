<?php

declare(strict_types=1);

namespace Modules\Wallet\App\Enums;

enum WalletHoldStatus: int
{
    case ACTIVE = 1;
    case CAPTURED = 2;
    case RELEASED = 3;
    case EXPIRED = 4;

    /**
     * A cart-level hold that was divided into per-order child holds at
     * checkout (multi-vendor checkout: one authorisation, N vendor orders).
     * Terminal for the parent — its value now lives on the children, which
     * are ordinary ACTIVE holds — and it never counts against `held_balance`
     * a second time, because the children already sum to its amount.
     */
    case SPLIT = 5;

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
        return in_array($this, [self::CAPTURED, self::RELEASED, self::EXPIRED, self::SPLIT], true);
    }

    public function countsAgainstHeld(): bool
    {
        return $this === self::ACTIVE;
    }
}
