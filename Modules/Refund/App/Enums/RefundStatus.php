<?php

declare(strict_types=1);

namespace Modules\Refund\App\Enums;

enum RefundStatus: int
{
    case PENDING = 1;
    case MANUAL_PENDING = 2;
    case SUCCEEDED = 3;
    case FAILED = 4;

    public function label(): string
    {
        return match ($this) {
            self::PENDING => __('refund::app.refund-status.pending'),
            self::MANUAL_PENDING => __('refund::app.refund-status.manual-pending'),
            self::SUCCEEDED => __('refund::app.refund-status.succeeded'),
            self::FAILED => __('refund::app.refund-status.failed'),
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

    /**
     * Statuses that reserve payment headroom (in-flight + completed).
     *
     * @return list<int>
     */
    public static function headroomReservingValues(): array
    {
        return [
            self::PENDING->value,
            self::MANUAL_PENDING->value,
            self::SUCCEEDED->value,
        ];
    }
}
