<?php

declare(strict_types=1);

namespace Modules\RecommendationEngine\App\Enums;

/**
 * The kind of product-to-product relation stored in `product_relations`.
 *
 * Stored as a tinyInteger column (Constitution Principle III — never a
 * database-native enum). Values: 1: SIMILAR, 2: FREQUENTLY_BOUGHT, 3: CURATED.
 */
enum ProductRelationType: int
{
    case SIMILAR = 1;
    case FREQUENTLY_BOUGHT = 2;
    case CURATED = 3;

    public function label(): string
    {
        return match ($this) {
            self::SIMILAR => __('recommendationengine::app.relation-types.similar'),
            self::FREQUENTLY_BOUGHT => __('recommendationengine::app.relation-types.frequently-bought'),
            self::CURATED => __('recommendationengine::app.relation-types.curated'),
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
