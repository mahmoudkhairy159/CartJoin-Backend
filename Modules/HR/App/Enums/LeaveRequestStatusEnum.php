<?php

namespace Modules\HR\App\Enums;

enum LeaveRequestStatusEnum: int
{
    // General
    case PENDING = 1;
    case APPROVED = 2;
    case REJECTED = 3;
    case CANCELLED = 4;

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

    /**
     * Check if a value is a valid LeaveRequestStatusEnum value.
     */
    public static function isValidValue(string $value): bool
    {
        return in_array($value, self::getValues(), true);
    }

    /**
     * Check if a name is a valid LeaveRequestStatusEnum name.
     */
    public static function isValidName(string $name): bool
    {
        return in_array($name, self::getNames(), true);
    }

    /**
     * Get a human-readable label for the leave request status.
     */
    public function label(): string
    {
        return match ($this) {
            self::PENDING => __('hr::app.leave_request_status.pending'),
            self::APPROVED => __('hr::app.leave_request_status.approved'),
            self::REJECTED => __('hr::app.leave_request_status.rejected'),
            self::CANCELLED => __('hr::app.leave_request_status.cancelled'),
        };
    }

    /**
     * Get all available leave request status types (values).
     */
    public static function getAvailableTypes(): array
    {
        return self::getValues();
    }
}
