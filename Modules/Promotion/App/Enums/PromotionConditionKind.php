<?php

declare(strict_types=1);

namespace Modules\Promotion\App\Enums;

enum PromotionConditionKind: int
{
    use PromotionKindHelpers;

    case Product = 1;
    case CartTotalAbove = 2;
    case CategoryIn = 3;
    case Custom = 255;

    public static function fromWire(string $type): self
    {
        return match ($type) {
            'product' => self::Product,
            'cart_total_above' => self::CartTotalAbove,
            'category_in' => self::CategoryIn,
            default => self::Custom,
        };
    }
}
