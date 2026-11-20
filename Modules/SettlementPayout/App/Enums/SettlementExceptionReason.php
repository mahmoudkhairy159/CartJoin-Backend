<?php

declare(strict_types=1);

namespace Modules\SettlementPayout\App\Enums;

enum SettlementExceptionReason: int
{
    case FUNDED_CAPTURE = 1;
    case ZERO_BUYER_PAID_SUBSIDY = 2;
    case UNPROVEN_REFUND_OWNERSHIP = 3;
    case UNPROVEN_REFUND_TIMING = 4;
    case INVALID_REFUND_LINE = 5;
    case UNPROVEN_FEE_REVERSAL = 6;
    case UNPROVEN_COD_CUSTODY = 7;
    case UNPROVEN_COD_REFUND_PAYER = 8;
    case OVERLAPPING_CHARGEBACK_REFUND = 9;
    case COD_REFUND_ALLOCATION_MISMATCH = 10;
    case UNALLOCATED_SHARED_CHARGEBACK = 11;

    public function key(): string
    {
        return strtolower($this->name);
    }

    public static function fromKey(string $key): ?self
    {
        foreach (self::cases() as $case) {
            if ($case->key() === $key) {
                return $case;
            }
        }

        return null;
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

    public static function isValidValue(int|string $value): bool
    {
        return ctype_digit((string) $value) && self::tryFrom((int) $value) !== null;
    }

    public static function isValidName(string $name): bool
    {
        return in_array($name, self::getNames(), true);
    }

    public function label(): string
    {
        return __('settlementpayout::app.exceptions.reason.'.str_replace('_', '-', $this->key()));
    }
}
