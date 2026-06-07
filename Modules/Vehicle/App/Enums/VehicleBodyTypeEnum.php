<?php

namespace Modules\Vehicle\App\Enums;

enum VehicleBodyTypeEnum: int
{
    case SEDAN = 1;
    case HATCHBACK = 2;
    case SUV = 3;
    case VAN = 4;
    case MINIVAN = 5;
    case BUS = 6;
    case MINIBUS = 7;
    case MICROBUS = 8;
    case OTHER = 9;

    /**
     * Get a human-readable label for the body type.
     */
    public function label(): string
    {
        return match ($this) {
            self::SEDAN => __('vehicle::app.body_types.sedan'),
            self::HATCHBACK => __('vehicle::app.body_types.hatchback'),
            self::SUV => __('vehicle::app.body_types.suv'),
            self::VAN => __('vehicle::app.body_types.van'),
            self::MINIVAN => __('vehicle::app.body_types.minivan'),
            self::BUS => __('vehicle::app.body_types.bus'),
            self::MINIBUS => __('vehicle::app.body_types.minibus'),
            self::MICROBUS => __('vehicle::app.body_types.microbus'),
            self::OTHER => __('vehicle::app.body_types.other'),
        };
    }

    /**
     * Get all body type values as an array of tiny integer values.
     */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }

    /**
     * Get all body type labels as an associative array [tinyint value => label].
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
     * Get the VehicleBodyTypeEnum from a given tinyint value.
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
