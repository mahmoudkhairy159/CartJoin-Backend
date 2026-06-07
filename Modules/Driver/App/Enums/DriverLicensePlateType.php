<?php

declare(strict_types=1);

namespace Modules\Driver\App\Enums;

enum DriverLicensePlateType: int
{
    case HIACE = 1;
    case COASTER = 2;
    case BUS_50_SEAT = 3;
    case PRIVATE_VEHICLES = 4;
    case TRUCKS = 5;

    public function label(): string
    {
        return match ($this) {
            self::HIACE => __('driver::app.plate_type.hiace'),
            self::COASTER => __('driver::app.plate_type.coaster'),
            self::BUS_50_SEAT => __('driver::app.plate_type.bus_50_seat'),
            self::PRIVATE_VEHICLES => __('driver::app.plate_type.private_vehicles'),
            self::TRUCKS => __('driver::app.plate_type.trucks'),
        };
    }

    /**
     * @return array<int>
     */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
