<?php

namespace Modules\HR\App\Enums;

enum LeaveTypeEnum: int
{
    case LEAVE = 1;
    case TIME_OFF = 2;

    /**
     * Get the localized label for the leave type.
     */
    public function label(): string
    {
        return match ($this) {
            self::LEAVE => __('hr::app.leave_requests.leave'),
            self::TIME_OFF => __('hr::app.leave_requests.time_off'),
        };
    }

    /**
     * Parse a string to its corresponding enum instance.
     */
    public static function fromString(string $type): ?self
    {
        return match (strtolower($type)) {
            'leave', 'annual_leave' => self::LEAVE,
            'time_off', 'sick_leave', 'emergency_leave', 'personal_leave' => self::TIME_OFF,
            default => null,
        };
    }

    /**
     * Get a string representation suitable for storage or comparison.
     */
    public function toString(): string
    {
        return match ($this) {
            self::LEAVE => 'leave',
            self::TIME_OFF => 'time_off',
        };
    }

    /**
     * Get all enum values as an array.
     */
    public static function getValues(): array
    {
        return array_column(self::cases(), 'value');
    }

    /**
     * Returns all possible option labels for UI dropdowns etc.
     */
    public static function options(): array
    {
        $options = [];
        foreach (self::cases() as $case) {
            $options[$case->value] = $case->label();
        }

        return $options;
    }
}
