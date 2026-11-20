<?php

declare(strict_types=1);

namespace Modules\SettlementPayout\App\Enums;

/**
 * Lifecycle of a manual Payout.
 *
 *  pending    ── created, awaiting processing
 *  processing ── finance marked the transfer as in-flight
 *  held       ── platform/tenant hold; release preserves unresolved transfer risk
 *  paid       ── terminal; transfer evidence recorded
 *  failed     ── transfer failed; retry returns to pending
 *  cancelled  ── terminal; voided
 *
 * An unknown outcome requires independently reviewed bank evidence.
 */
enum PayoutStatus: int
{
    case PENDING = 1;
    case PROCESSING = 2;
    case HELD = 3;
    case PAID = 4;
    case FAILED = 5;
    case CANCELLED = 6;
    case OUTCOME_UNKNOWN = 7;

    public function label(): string
    {
        return match ($this) {
            self::PENDING => __('settlementpayout::app.payout-status.pending'),
            self::PROCESSING => __('settlementpayout::app.payout-status.processing'),
            self::HELD => __('settlementpayout::app.payout-status.held'),
            self::PAID => __('settlementpayout::app.payout-status.paid'),
            self::FAILED => __('settlementpayout::app.payout-status.failed'),
            self::CANCELLED => __('settlementpayout::app.payout-status.cancelled'),
            self::OUTCOME_UNKNOWN => __('settlementpayout::app.payout-status.outcome-unknown'),
        };
    }

    public function isTerminal(): bool
    {
        return in_array($this, [self::PAID, self::CANCELLED], true);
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
