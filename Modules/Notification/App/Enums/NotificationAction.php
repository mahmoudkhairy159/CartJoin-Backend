<?php

declare(strict_types=1);

namespace Modules\Notification\App\Enums;

enum NotificationAction: int
{
    case CUSTOMER = 1;
    case ORDER = 2;
    case PAYMENT = 3;
    case TENANT = 4;
    case SYSTEM = 5;

    public function label(): string
    {
        return match ($this) {
            self::CUSTOMER => 'Customer',
            self::ORDER => 'Order',
            self::PAYMENT => 'Payment',
            self::TENANT => 'Tenant',
            self::SYSTEM => 'System',
        };
    }

    public function icon(): string
    {
        return match ($this) {
            self::CUSTOMER => 'fas fa-user',
            self::ORDER => 'fas fa-shopping-cart',
            self::PAYMENT => 'fas fa-credit-card',
            self::TENANT => 'fas fa-store',
            self::SYSTEM => 'fas fa-bell',
        };
    }

    public function color(): string
    {
        return match ($this) {
            self::CUSTOMER => 'blue',
            self::ORDER => 'green',
            self::PAYMENT => 'purple',
            self::TENANT => 'teal',
            self::SYSTEM => 'gray',
        };
    }
}
