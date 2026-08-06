<?php

declare(strict_types=1);

namespace Modules\Wallet\App\Enums;

enum WalletLedgerEntryType: int
{
    case REFUND_CREDIT = 1;
    case REFUND_RESTORATION_CREDIT = 2;
    case GOODWILL_CREDIT = 3;
    case MANUAL_CREDIT = 4;
    case MANUAL_DEBIT = 5;
    case CHECKOUT_DEBIT = 6;
    case REVERSAL_CREDIT = 7;
    case REVERSAL_DEBIT = 8;
    case CORRECTION_CREDIT = 9;
    case CORRECTION_DEBIT = 10;
    case MIGRATION_CREDIT = 11;
    case MIGRATION_DEBIT = 12;
    case RECOVERY_OFFSET_DEBIT = 13;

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

    /** Whether this entry credits (increases) the posted balance. */
    public function isCredit(): bool
    {
        return in_array($this, [
            self::REFUND_CREDIT,
            self::REFUND_RESTORATION_CREDIT,
            self::GOODWILL_CREDIT,
            self::MANUAL_CREDIT,
            self::REVERSAL_CREDIT,
            self::CORRECTION_CREDIT,
            self::MIGRATION_CREDIT,
        ], true);
    }

    /** Whether this entry debits (decreases) the posted balance. */
    public function isDebit(): bool
    {
        return ! $this->isCredit();
    }
}
