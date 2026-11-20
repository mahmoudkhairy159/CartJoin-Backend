<?php

declare(strict_types=1);

namespace Modules\SettlementPayout\App\Enums;

enum SettlementPaymentEvidenceKind: int
{
    case CHARGEBACK = 1;
    case CHARGEBACK_REVERSAL = 2;
    case MARKETPLACE_COD = 3;
    case SELLER_COD = 4;
    case MARKETPLACE_COD_REFUND = 5;
    case SELLER_COD_REFUND = 6;
    case SECOND_CHARGEBACK = 7;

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
        return __('settlementpayout::app.payment-evidence.kind.'.strtolower($this->name));
    }

    public function isCod(): bool
    {
        return in_array($this, [self::MARKETPLACE_COD, self::SELLER_COD, self::MARKETPLACE_COD_REFUND, self::SELLER_COD_REFUND], true);
    }

    public function isCodRefund(): bool
    {
        return in_array($this, [self::MARKETPLACE_COD_REFUND, self::SELLER_COD_REFUND], true);
    }
}
