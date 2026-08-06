<?php

declare(strict_types=1);

namespace Modules\RecommendationEngine\App\Enums;

/**
 * Where a tenant-curated (pinned) `product_relations` row applies. Null on a
 * row means "any placement".
 *
 * Stored as a tinyInteger column. Values: 1: PRODUCT_PAGE, 2: CART_PAGE,
 * 3: HOMEPAGE, 4: CHECKOUT_PAGE.
 */
enum RecommendationPlacement: int
{
    case PRODUCT_PAGE = 1;
    case CART_PAGE = 2;
    case HOMEPAGE = 3;
    case CHECKOUT_PAGE = 4;

    public function label(): string
    {
        return match ($this) {
            self::PRODUCT_PAGE => __('recommendationengine::app.placements.product-page'),
            self::CART_PAGE => __('recommendationengine::app.placements.cart-page'),
            self::HOMEPAGE => __('recommendationengine::app.placements.homepage'),
            self::CHECKOUT_PAGE => __('recommendationengine::app.placements.checkout-page'),
        };
    }

    public static function getValues(): array
    {
        return array_column(self::cases(), 'value');
    }

    public static function getNames(): array
    {
        return array_column(self::cases(), 'name');
    }

    public static function toArray(): array
    {
        return array_combine(
            array_column(self::cases(), 'name'),
            array_column(self::cases(), 'value'),
        );
    }

    public static function isValidValue(int|string $value): bool
    {
        return in_array((string) $value, array_map(fn (self $c) => (string) $c->value, self::cases()), true);
    }

    public static function isValidName(string $name): bool
    {
        return in_array($name, self::getNames(), true);
    }

    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }

    public static function labels(): array
    {
        return array_map(fn (self $case) => $case->label(), self::cases());
    }
}
