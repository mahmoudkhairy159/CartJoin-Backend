<?php

declare(strict_types=1);

namespace Modules\Coupon\App\Enums;

/**
 * REQ-042-004 lifecycle of a single redemption record.
 *
 * pending   — order placed, usage reserved (counts against the caps)
 * confirmed — payment succeeded, usage permanent (counts against the caps)
 * released  — payment failed / order cancelled, usage reverted (does NOT count)
 */
enum CouponRedemptionStatus: string
{
    case PENDING = 'pending';
    case CONFIRMED = 'confirmed';
    case RELEASED = 'released';

    public function label(): string
    {
        return match ($this) {
            self::PENDING => __('coupon::app.redemptions.status.pending'),
            self::CONFIRMED => __('coupon::app.redemptions.status.confirmed'),
            self::RELEASED => __('coupon::app.redemptions.status.released'),
        };
    }

    /**
     * Statuses that consume a usage slot against the global / per-user caps.
     */
    public static function consumingValues(): array
    {
        return [self::PENDING->value, self::CONFIRMED->value];
    }

    /**
     * Get all enum values as an array.
     */
    public static function getValues(): array
    {
        return array_column(self::cases(), 'value');
    }

    /**
     * Get all enum names as an array.
     */
    public static function getNames(): array
    {
        return array_column(self::cases(), 'name');
    }

    /**
     * Get all enum cases as [name => value] pairs.
     */
    public static function toArray(): array
    {
        return array_combine(
            array_column(self::cases(), 'name'),
            array_column(self::cases(), 'value')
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
        return array_map(fn ($case) => $case->label(), self::cases());
    }
}
