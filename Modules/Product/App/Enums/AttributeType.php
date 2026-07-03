<?php

declare(strict_types=1);

namespace Modules\Product\App\Enums;

enum AttributeType: int
{
    case SELECT = 1;
    case TEXT = 2;
    case COLOR = 3;
    case BOOLEAN = 4;

    public function label(): string
    {
        return match ($this) {
            self::SELECT => __('product::app.attributes.type.select'),
            self::TEXT => __('product::app.attributes.type.text'),
            self::COLOR => __('product::app.attributes.type.color'),
            self::BOOLEAN => __('product::app.attributes.type.boolean'),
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
