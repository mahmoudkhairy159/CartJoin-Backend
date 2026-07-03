<?php

declare(strict_types=1);

namespace Modules\Pricing\App\Enums;

/**
 * Price tier type for a product_prices row.
 *
 * Stored as an unsigned TINYINT (not a string enum) per the project's standing
 * enum rule — see Modules/ContactMessage/App/Enums/ContactMessageStatus.php
 * for the canonical pattern.
 */
enum ProductPriceType: int
{
    case REGULAR = 1;
    case WHOLESALE = 2;
    case MEMBER = 3;

    public function label(): string
    {
        return match ($this) {
            self::REGULAR => __('pricing::app.product-price.type.regular'),
            self::WHOLESALE => __('pricing::app.product-price.type.wholesale'),
            self::MEMBER => __('pricing::app.product-price.type.member'),
        };
    }

    /**
     * @return int[]
     */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }

    /**
     * @return string[]
     */
    public static function labels(): array
    {
        return array_map(fn (self $case) => $case->label(), self::cases());
    }
}
