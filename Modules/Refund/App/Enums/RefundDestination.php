<?php

declare(strict_types=1);

namespace Modules\Refund\App\Enums;

/**
 * Refund destination (T025 / data-model §10).
 *
 * Distinguishes a refund issued to the ORIGINAL_PAYMENT method from one
 * credited to the customer's WALLET (store credit). Refund remains the
 * authority for status and amount; a Wallet destination becomes successful
 * through Refund's internal-destination path and dispatches RefundSucceeded.
 */
enum RefundDestination: int
{
    case ORIGINAL_PAYMENT = 1;
    case WALLET = 2;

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

    public function isWallet(): bool
    {
        return $this === self::WALLET;
    }
}
