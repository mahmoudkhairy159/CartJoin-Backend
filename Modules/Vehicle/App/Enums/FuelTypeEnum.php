<?php

namespace Modules\Vehicle\App\Enums;

enum FuelTypeEnum: int
{
    case PETROL = 1; // Benzin
    case DIESEL = 2;
    case ELECTRIC = 3;
    case HYBRID = 4;
    case LPG = 5; // Gas
    case HYDROGEN = 6;

    /**
     * Get a human-readable label for the fuel type.
     */
    public function label(): string
    {
        return match ($this) {
            self::PETROL => __('vehicle::app.fuel_types.petrol'),
            self::DIESEL => __('vehicle::app.fuel_types.diesel'),
            self::ELECTRIC => __('vehicle::app.fuel_types.electric'),
            self::HYBRID => __('vehicle::app.fuel_types.hybrid'),
            self::LPG => __('vehicle::app.fuel_types.lpg'),
            self::HYDROGEN => __('vehicle::app.fuel_types.hydrogen'),
        };
    }

    /**
     * Get all fuel type values as an array.
     */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }

    /**
     * Get all fuel type labels as an associative array [value => label].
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
     * Get the FuelTypeEnum from a given value.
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
