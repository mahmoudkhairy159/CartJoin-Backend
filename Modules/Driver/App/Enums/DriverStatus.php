<?php

namespace Modules\Driver\App\Enums;

enum DriverStatus: int
{
    case ACTIVE = 1;
    case INACTIVE = 0;
 

    /**
     * Get the display name for the status.
     */
    public function label(): string
    {
        return match ($this) {
            self::ACTIVE => __('driver::app.status.active'),
            self::INACTIVE => __('driver::app.status.inactive'),

        };
    }

    /**
     * Get all status values as an array.
     */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }

    /**
     * Get all status labels as an associative array [value => label].
     */
    public static function labels(): array
    {
        $labels = [];
        foreach (self::cases() as $case) {
            $labels[$case->value] = $case->label();
        }

        return $labels;
    }

    /**
     * Get the DriverStatus enum from value.
     */
    public static function fromValue(int $value): ?self
    {
        foreach (self::cases() as $case) {
            if ($case->value === $value) {
                return $case;
            }
        }

        return null;
    }
}
