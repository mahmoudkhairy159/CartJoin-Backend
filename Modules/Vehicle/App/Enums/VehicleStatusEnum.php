<?php

namespace Modules\Vehicle\App\Enums;

enum VehicleStatusEnum: int
{
    case ACTIVE = 1;
    case MAINTENANCE = 2;
    case INACTIVE = 0;
    case BREAKDOWN = 3;

    /**
     * Get a human-readable label for the status.
     */
    public function label(): string
    {
        return match ($this) {
            self::ACTIVE => __('vehicle::app.status.active'),
            self::MAINTENANCE => __('vehicle::app.status.maintenance'),
            self::INACTIVE => __('vehicle::app.status.inactive'),
            self::BREAKDOWN => __('vehicle::app.status.breakdown'),
        };
    }

    /**
     * Get all status values as array.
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
     * Get the VehicleStatusEnum enum from value.
     */
    public static function fromValue(string $value): ?self
    {
        foreach (self::cases() as $case) {
            if ($case->value === $value) {
                return $case;
            }
        }

        return null;
    }
}
