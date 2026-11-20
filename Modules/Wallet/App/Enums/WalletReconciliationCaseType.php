<?php

declare(strict_types=1);

namespace Modules\Wallet\App\Enums;

enum WalletReconciliationCaseType: int
{
    case BALANCE_DRIFT = 1;
    case HELD_BALANCE_DRIFT = 2;
    case STALE_HOLD = 3;
    case CAPTURE_MISMATCH = 4;
    case ORDER_ALLOCATION_MISMATCH = 5;
    case REFUND_RESTORATION_MISMATCH = 6;
    case TENANT_CURRENCY_MISMATCH = 7;
    case IDEMPOTENCY_CONFLICT = 8;
    case NEGATIVE_RECOVERY = 9;
    case INTEGRATION_FAILURE = 10;
    case SOURCE_MISMATCH = 11;
    case RETAINED_HOLD = 12;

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
}
