<?php

declare(strict_types=1);

namespace Modules\SettlementPayout\App\Enums;

/**
 * Outcome of processing an idempotent PayoutEvent.
 *
 *  processed ── the transition was applied
 *  ignored   ── a duplicate idempotency key; prior result returned
 *  failed    ── processing failed (sanitized failure_message recorded)
 */
enum PayoutEventProcessingStatus: int
{
    case PROCESSED = 1;
    case IGNORED = 2;
    case FAILED = 3;

    public function label(): string
    {
        return match ($this) {
            self::PROCESSED => __('settlementpayout::app.payout-event-processing-status.processed'),
            self::IGNORED => __('settlementpayout::app.payout-event-processing-status.ignored'),
            self::FAILED => __('settlementpayout::app.payout-event-processing-status.failed'),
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
