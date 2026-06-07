<?php

namespace Modules\HR\App\Enums;

enum LeaveRequestTypeEnum: int
{
    case ANNUAL_LEAVE = 1;
    case SICK_LEAVE = 2;
    case EMERGENCY_LEAVE = 3;
    case PERSONAL_LEAVE = 4;

    public function label(): string
    {
        return match ($this) {
            self::ANNUAL_LEAVE => __('hr::app.leave_request_type.annual_leave'),
            self::SICK_LEAVE => __('hr::app.leave_request_type.sick_leave'),
            self::EMERGENCY_LEAVE => __('hr::app.leave_request_type.emergency_leave'),
            self::PERSONAL_LEAVE => __('hr::app.leave_request_type.personal_leave'),
        };
    }

    public static function fromString(string $type): ?self
    {
        return match ($type) {
            'annual_leave' => self::ANNUAL_LEAVE,
            'sick_leave' => self::SICK_LEAVE,
            'emergency_leave' => self::EMERGENCY_LEAVE,
            'personal_leave' => self::PERSONAL_LEAVE,
            default => null,
        };
    }

    public function toString(): string
    {
        return match ($this) {
            self::ANNUAL_LEAVE => 'annual_leave',
            self::SICK_LEAVE => 'sick_leave',
            self::EMERGENCY_LEAVE => 'emergency_leave',
            self::PERSONAL_LEAVE => 'personal_leave',
        };
    }

    /**
     * Get all enum values as an array.
     */
    public static function getValues(): array
    {
        return array_column(self::cases(), 'value');
    }
}
