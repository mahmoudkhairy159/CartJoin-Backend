<?php

declare(strict_types=1);

namespace Modules\Product\App\Enums;

enum WeightUnit: int
{
    case G = 1;
    case KG = 2;
    case LB = 3;

    public function label(): string
    {
        return match ($this) {
            self::G => __('product::app.products.weight_unit.g'),
            self::KG => __('product::app.products.weight_unit.kg'),
            self::LB => __('product::app.products.weight_unit.lb'),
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
