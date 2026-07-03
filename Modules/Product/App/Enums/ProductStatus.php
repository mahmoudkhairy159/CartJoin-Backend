<?php

declare(strict_types=1);

namespace Modules\Product\App\Enums;

enum ProductStatus: int
{
    case DRAFT = 1;
    case ACTIVE = 2;
    case INACTIVE = 3;
    case ARCHIVED = 4;
    case UNDER_REVIEW = 5;

    public function label(): string
    {
        return match ($this) {
            self::DRAFT => __('product::app.products.status.draft'),
            self::ACTIVE => __('product::app.products.status.active'),
            self::INACTIVE => __('product::app.products.status.inactive'),
            self::ARCHIVED => __('product::app.products.status.archived'),
            self::UNDER_REVIEW => __('product::app.products.status.under_review'),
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
