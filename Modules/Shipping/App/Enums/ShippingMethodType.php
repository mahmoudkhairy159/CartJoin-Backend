<?php

declare(strict_types=1);

namespace Modules\Shipping\App\Enums;

enum ShippingMethodType: int
{
    case FLAT_RATE = 1;
    case WEIGHT_BASED = 2;
    case FREE = 3;
    case PICKUP = 4;

    public function label(): string
    {
        return match ($this) {
            self::FLAT_RATE => __('shipping::app.enums.method_type.flat_rate'),
            self::WEIGHT_BASED => __('shipping::app.enums.method_type.weight_based'),
            self::FREE => __('shipping::app.enums.method_type.free'),
            self::PICKUP => __('shipping::app.enums.method_type.pickup'),
        };
    }

    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }

    public static function labels(): array
    {
        return array_map(fn ($case) => $case->label(), self::cases());
    }
}
