<?php

namespace Modules\Vehicle\App\Enums;

enum GearBoxEnum: int
{
    case MANUAL = 1;
    case AUTOMATIC = 2;
    case SEMI_AUTOMATIC = 3;
    case CVT = 4;
    case DUAL_CLUTCH = 5;
    case OTHER = 6;

    /**
     * Get a human-readable label for the gearbox type.
     */
    public function label(): string
    {
        return match ($this) {
            self::MANUAL => __('vehicle::app.gearbox.manual'),
            self::AUTOMATIC => __('vehicle::app.gearbox.automatic'),
            self::SEMI_AUTOMATIC => __('vehicle::app.gearbox.semi_automatic'),
            self::CVT => __('vehicle::app.gearbox.cvt'),
            self::DUAL_CLUTCH => __('vehicle::app.gearbox.dual_clutch'),
            self::OTHER => __('vehicle::app.gearbox.other'),
        };
    }

    /**
     * Get all gearbox type values as an array.
     */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }

    /**
     * Get all gearbox labels as an associative array [value => label].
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
     * Get the GearBoxEnum from a given value.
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
