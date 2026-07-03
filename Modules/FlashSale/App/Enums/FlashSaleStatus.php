<?php

declare(strict_types=1);

namespace Modules\FlashSale\App\Enums;

enum FlashSaleStatus: int
{
    case DRAFT = 1;
    case ACTIVE = 2;
    case ENDED = 3;
    case CANCELLED = 4;

    public function label(): string
    {
        return match ($this) {
            self::DRAFT => __('flashsale::app.flash-sales.status.draft'),
            self::ACTIVE => __('flashsale::app.flash-sales.status.active'),
            self::ENDED => __('flashsale::app.flash-sales.status.ended'),
            self::CANCELLED => __('flashsale::app.flash-sales.status.cancelled'),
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
