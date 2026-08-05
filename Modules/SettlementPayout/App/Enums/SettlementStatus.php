<?php

declare(strict_types=1);

namespace Modules\SettlementPayout\App\Enums;

/**
 * Lifecycle of a Settlement statement.
 *
 *  generating    ── period locked, lines being written (transient)
 *  closed        ── immutable statement ready for review/approval
 *  approved      ── finance-approved; payout created/creating
 *  payout_pending── approved, payout exists but not yet paid
 *  paid          ── terminal; a paid payout exists
 *  disputed      ── under dispute; resolution returns to closed
 *  failed        ── generation failed; no partial closed statement remains
 *
 * `closed`, `approved`, `payout_pending`, and `paid` statements have
 * immutable lines (REQ-058-007).
 */
enum SettlementStatus: int
{
    case GENERATING = 1;
    case CLOSED = 2;
    case APPROVED = 3;
    case PAYOUT_PENDING = 4;
    case PAID = 5;
    case DISPUTED = 6;
    case FAILED = 7;

    public function label(): string
    {
        return match ($this) {
            self::GENERATING => __('settlementpayout::app.settlement-status.generating'),
            self::CLOSED => __('settlementpayout::app.settlement-status.closed'),
            self::APPROVED => __('settlementpayout::app.settlement-status.approved'),
            self::PAYOUT_PENDING => __('settlementpayout::app.settlement-status.payout-pending'),
            self::PAID => __('settlementpayout::app.settlement-status.paid'),
            self::DISPUTED => __('settlementpayout::app.settlement-status.disputed'),
            self::FAILED => __('settlementpayout::app.settlement-status.failed'),
        };
    }

    /**
     * Statuses whose statement lines are immutable.
     */
    public static function immutable(): array
    {
        return [
            self::CLOSED->value,
            self::APPROVED->value,
            self::PAYOUT_PENDING->value,
            self::PAID->value,
        ];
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
