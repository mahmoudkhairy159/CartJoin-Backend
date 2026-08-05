<?php

declare(strict_types=1);

namespace Modules\SettlementPayout\App\Enums;

/**
 * Kind of transition recorded on a PayoutEvent (append-only evidence).
 */
enum PayoutEventType: string
{
    case CREATED = 'created';
    case PROCESSING = 'processing';
    case HELD = 'held';
    case RELEASED = 'released';
    case PAID = 'paid';
    case FAILED = 'failed';
    case RETRIED = 'retried';
    case CANCELLED = 'cancelled';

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
        return in_array((string) $value, self::getValues(), true);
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
