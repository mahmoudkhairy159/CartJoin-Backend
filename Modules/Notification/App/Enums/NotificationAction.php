<?php

namespace Modules\Notification\App\Enums;

enum NotificationAction: int
{
    case TRIP = 1;
    case LEAVE_REQUEST = 2;
    case RESIGNATION = 3;
    case PAYSLIP = 4;
    case DYNAMIC_ROUTE = 5;
    case SPECIAL_REQUEST = 6;
    case ROUTES = 7;
    case EMERGENCY = 8;
    case MAINTENANCE = 9;


    public function label(): string
    {
        return match ($this) {
            self::TRIP => 'Trip',
            self::LEAVE_REQUEST => 'Leave Request',
            self::RESIGNATION => 'Resignation',
            self::PAYSLIP => 'Payslip',
            self::DYNAMIC_ROUTE => 'Dynamic Route',
            self::SPECIAL_REQUEST => 'Special Request',
        };
    }

    public function icon(): string
    {
        return match ($this) {
            self::TRIP => 'fas fa-plane',
            self::LEAVE_REQUEST => 'fas fa-clock',
            self::RESIGNATION => 'fas fa-sign-out-alt',
            self::PAYSLIP => 'fas fa-file-alt',
        };
    }

    public function color(): string
    {
        return match ($this) {
            self::TRIP => 'blue',
            self::LEAVE_REQUEST => 'green',
            self::RESIGNATION => 'red',
            self::PAYSLIP => 'purple',
        };
    }
}