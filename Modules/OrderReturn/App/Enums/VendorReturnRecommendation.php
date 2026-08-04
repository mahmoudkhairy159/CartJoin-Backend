<?php

declare(strict_types=1);

namespace Modules\OrderReturn\App\Enums;

/**
 * A vendor admin's advisory verdict on their own return line (REQ-053-003).
 *
 * Deliberately NOT a status: the Tenant Admin holds the only authority that
 * moves a ReturnRequest, mirroring Order's cancellation-authority precedent.
 */
enum VendorReturnRecommendation: int
{
    case APPROVE = 1;
    case REJECT = 2;

    public function label(): string
    {
        return match ($this) {
            self::APPROVE => __('orderreturn::app.vendor-recommendation.approve'),
            self::REJECT => __('orderreturn::app.vendor-recommendation.reject'),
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
