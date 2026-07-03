<?php

declare(strict_types=1);

namespace Modules\Product\App\Enums;

enum ProductType: int
{
    case SIMPLE = 1;
    case VARIABLE = 2;

    public function label(): string
    {
        return match ($this) {
            self::SIMPLE => __('product::app.products.type.simple'),
            self::VARIABLE => __('product::app.products.type.variable'),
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
