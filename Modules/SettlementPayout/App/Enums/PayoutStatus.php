<?php

declare(strict_types=1);

namespace Modules\SettlementPayout\App\Enums;

/**
 * Lifecycle of a manual Payout.
 *
 *  pending    ── created, awaiting processing
 *  processing ── finance marked the transfer as in-flight
 *  held       ── platform/tenant hold; release returns to pending
 *  paid       ── terminal; transfer evidence recorded
 *  failed     ── transfer failed; retry returns to pending
 *  cancelled  ── terminal; voided
 *
 * Allowed transitions (REQ-058-013):
 *  pending    -> processing | held | cancelled
 *  processing -> paid | failed
 *  held       -> pending | cancelled
 *  failed     -> pending (retry)
 */
enum PayoutStatus: string
{
    case PENDING = 'pending';
    case PROCESSING = 'processing';
    case HELD = 'held';
    case PAID = 'paid';
    case FAILED = 'failed';
    case CANCELLED = 'cancelled';

    public function label(): string
    {
        return match ($this) {
            self::PENDING => __('settlementpayout::app.payout-status.pending'),
            self::PROCESSING => __('settlementpayout::app.payout-status.processing'),
            self::HELD => __('settlementpayout::app.payout-status.held'),
            self::PAID => __('settlementpayout::app.payout-status.paid'),
            self::FAILED => __('settlementpayout::app.payout-status.failed'),
            self::CANCELLED => __('settlementpayout::app.payout-status.cancelled'),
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
