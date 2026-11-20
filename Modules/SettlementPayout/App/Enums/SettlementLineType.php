<?php

declare(strict_types=1);

namespace Modules\SettlementPayout\App\Enums;

/**
 * Kind of financial effect recorded on a settlement line.
 *
 * Vendor credits (positive): sale, manual_adjustment, carry_forward.
 * Deductions (negative): commission, refund, return, chargeback, fee.
 *
 * Sign is enforced at the service boundary per REQ-058-005 — positive vendor
 * credits and negative deductions.
 */
enum SettlementLineType: int
{
    case SALE = 1;
    case COMMISSION = 2;
    case REFUND = 3;
    case RETURN = 4;
    case CHARGEBACK = 5;
    case FEE = 6;
    case MANUAL_ADJUSTMENT = 7;
    case CARRY_FORWARD = 8;
    case PAYOUT_RETURN = 9;
    case CHARGEBACK_REVERSAL = 10;
    case COD_CUSTODY = 11;

    public function label(): string
    {
        return match ($this) {
            self::SALE => __('settlementpayout::app.line-type.sale'),
            self::COMMISSION => __('settlementpayout::app.line-type.commission'),
            self::REFUND => __('settlementpayout::app.line-type.refund'),
            self::RETURN => __('settlementpayout::app.line-type.return'),
            self::CHARGEBACK => __('settlementpayout::app.line-type.chargeback'),
            self::FEE => __('settlementpayout::app.line-type.fee'),
            self::MANUAL_ADJUSTMENT => __('settlementpayout::app.line-type.manual-adjustment'),
            self::CARRY_FORWARD => __('settlementpayout::app.line-type.carry-forward'),
            self::PAYOUT_RETURN => __('settlementpayout::app.line-type.payout-return'),
            self::CHARGEBACK_REVERSAL => __('settlementpayout::app.line-type.chargeback-reversal'),
            self::COD_CUSTODY => __('settlementpayout::app.line-type.cod-custody'),
        };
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
        return array_combine(
            array_column(self::cases(), 'name'),
            array_column(self::cases(), 'value'),
        );
    }

    public static function isValidValue(int|string $value): bool
    {
        if (! is_numeric($value)) {
            return false;
        }

        return in_array((int) $value, self::getValues(), true);
    }

    public static function isValidName(string $name): bool
    {
        return in_array($name, self::getNames(), true);
    }

    public static function values(): array
    {
        return self::getValues();
    }

    public static function labels(): array
    {
        return array_map(fn (self $case) => $case->label(), self::cases());
    }
}
