<?php

declare(strict_types=1);

namespace Modules\SettlementPayout\App\Enums;

/**
 * Kind of transition recorded on a PayoutEvent (append-only evidence).
 */
enum PayoutEventType: int
{
    case CREATED = 1;
    case PROCESSING = 2;
    case HELD = 3;
    case RELEASED = 4;
    case PAID = 5;
    case FAILED = 6;
    case RETRIED = 7;
    case CANCELLED = 8;
    case RECOVERED = 9;
    case OUTCOME_UNKNOWN = 10;
    case EVIDENCE_VERIFIED = 11;

    public function label(): string
    {
        return match ($this) {
            self::CREATED => __('settlementpayout::app.payout-event-type.created'),
            self::PROCESSING => __('settlementpayout::app.payout-event-type.processing'),
            self::HELD => __('settlementpayout::app.payout-event-type.held'),
            self::RELEASED => __('settlementpayout::app.payout-event-type.released'),
            self::PAID => __('settlementpayout::app.payout-event-type.paid'),
            self::FAILED => __('settlementpayout::app.payout-event-type.failed'),
            self::RETRIED => __('settlementpayout::app.payout-event-type.retried'),
            self::CANCELLED => __('settlementpayout::app.payout-event-type.cancelled'),
            self::RECOVERED => __('settlementpayout::app.payout-event-type.recovered'),
            self::OUTCOME_UNKNOWN => __('settlementpayout::app.payout-event-type.outcome-unknown'),
            self::EVIDENCE_VERIFIED => __('settlementpayout::app.payout-event-type.evidence-verified'),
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
