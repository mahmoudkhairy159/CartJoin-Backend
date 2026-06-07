<?php

declare(strict_types=1);

namespace Modules\Driver\App\Enums;

enum DriverLicenseClass: int
{
    case OLD_FIRST_CLASS = 1;
    case OLD_SECOND_CLASS = 2;
    case OLD_THIRD_CLASS = 3;
    case OLD_PRIVATE_CLASS = 4;
    case A_MOTORCYCLES = 5;
    case A1_MOTORCYCLES_125CC = 6;
    case B_PRIVATE_VEHICLES = 7;
    case B1_THREE_WHEELED = 8;
    case C_TRUCKS = 9;
    case C1_PICKUP = 10;
    case D_BUSES = 11;
    case D1_MICROBUSES = 12;
    case BE_PRIVATE_LARGE_TRAILER = 13;
    case C1E_PICKUP_TRAILER = 14;
    case CE_PICKUP_CONTAINER = 15;
    case DE_BUSES_TRAILER = 16;

    public function type(): string
    {
        return match ($this) {
            self::OLD_FIRST_CLASS,
            self::OLD_SECOND_CLASS,
            self::OLD_THIRD_CLASS,
            self::OLD_PRIVATE_CLASS => 'OLD',
            self::A_MOTORCYCLES => 'A',
            self::A1_MOTORCYCLES_125CC => 'A1',
            self::B_PRIVATE_VEHICLES => 'B',
            self::B1_THREE_WHEELED => 'B1',
            self::C_TRUCKS => 'C',
            self::C1_PICKUP => 'C1',
            self::D_BUSES => 'D',
            self::D1_MICROBUSES => 'D1',
            self::BE_PRIVATE_LARGE_TRAILER => 'BE',
            self::C1E_PICKUP_TRAILER => 'C1E',
            self::CE_PICKUP_CONTAINER => 'CE',
            self::DE_BUSES_TRAILER => 'DE',
        };
    }

    public function description(): string
    {
        return match ($this) {
            self::OLD_FIRST_CLASS => __('driver::app.license_class.old_first_class'),
            self::OLD_SECOND_CLASS => __('driver::app.license_class.old_second_class'),
            self::OLD_THIRD_CLASS => __('driver::app.license_class.old_third_class'),
            self::OLD_PRIVATE_CLASS => __('driver::app.license_class.old_private_class'),
            self::A_MOTORCYCLES => __('driver::app.license_class.a_motorcycles'),
            self::A1_MOTORCYCLES_125CC => __('driver::app.license_class.a1_motorcycles_125cc'),
            self::B_PRIVATE_VEHICLES => __('driver::app.license_class.b_private_vehicles'),
            self::B1_THREE_WHEELED => __('driver::app.license_class.b1_three_wheeled'),
            self::C_TRUCKS => __('driver::app.license_class.c_trucks'),
            self::C1_PICKUP => __('driver::app.license_class.c1_pickup'),
            self::D_BUSES => __('driver::app.license_class.d_buses'),
            self::D1_MICROBUSES => __('driver::app.license_class.d1_microbuses'),
            self::BE_PRIVATE_LARGE_TRAILER => __('driver::app.license_class.be_private_large_trailer'),
            self::C1E_PICKUP_TRAILER => __('driver::app.license_class.c1e_pickup_trailer'),
            self::CE_PICKUP_CONTAINER => __('driver::app.license_class.ce_pickup_container'),
            self::DE_BUSES_TRAILER => __('driver::app.license_class.de_buses_trailer'),
        };
    }

    public function label(): string
    {
        return sprintf('%s (%s)', $this->type(), $this->description());
    }

    /**
     * @return array<int>
     */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
