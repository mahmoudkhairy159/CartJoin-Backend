<?php

declare(strict_types=1);

namespace Modules\RecommendationEngine\App\Enums;

/**
 * Identifies a recommendation rail. Used by `recommendation_rankings`
 * (trending/bestseller global lists) and `recommendation_metrics`
 * (per-rail impression/click rollup).
 *
 * Stored as a tinyInteger column. Values: 1: RELATED, 2: FREQUENTLY_BOUGHT,
 * 3: RECENTLY_VIEWED, 4: PERSONALIZED, 5: TRENDING, 6: BESTSELLER.
 */
enum RecommendationRail: int
{
    case RELATED = 1;
    case FREQUENTLY_BOUGHT = 2;
    case RECENTLY_VIEWED = 3;
    case PERSONALIZED = 4;
    case TRENDING = 5;
    case BESTSELLER = 6;

    public static function fromTrackingKey(string $key): self
    {
        return self::tryFrom((int) $key) ?? match ($key) {
            'frequently_bought', 'fbt' => self::FREQUENTLY_BOUGHT,
            'recently_viewed' => self::RECENTLY_VIEWED,
            'personalized' => self::PERSONALIZED,
            'trending' => self::TRENDING,
            'bestseller' => self::BESTSELLER,
            default => self::RELATED,
        };
    }

    public function label(): string
    {
        return match ($this) {
            self::RELATED => __('recommendationengine::app.rails.related'),
            self::FREQUENTLY_BOUGHT => __('recommendationengine::app.rails.frequently-bought'),
            self::RECENTLY_VIEWED => __('recommendationengine::app.rails.recently-viewed'),
            self::PERSONALIZED => __('recommendationengine::app.rails.personalized'),
            self::TRENDING => __('recommendationengine::app.rails.trending'),
            self::BESTSELLER => __('recommendationengine::app.rails.bestseller'),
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
