<?php

declare(strict_types=1);

namespace Modules\RecommendationEngine\App\Enums;

/**
 * The scope a product is excluded from by a tenant's
 * `recommendation_exclusions` row. `ALL` applies to every rail.
 *
 * Stored as a tinyInteger column. Values: 1: ALL, 2: SIMILAR, 3: FBT,
 * 4: PERSONALIZED, 5: TRENDING.
 */
enum RecommendationExclusionScope: int
{
    case ALL = 1;
    case SIMILAR = 2;
    case FBT = 3;
    case PERSONALIZED = 4;
    case TRENDING = 5;

    public function label(): string
    {
        return match ($this) {
            self::ALL => __('recommendationengine::app.exclusion-scopes.all'),
            self::SIMILAR => __('recommendationengine::app.exclusion-scopes.similar'),
            self::FBT => __('recommendationengine::app.exclusion-scopes.fbt'),
            self::PERSONALIZED => __('recommendationengine::app.exclusion-scopes.personalized'),
            self::TRENDING => __('recommendationengine::app.exclusion-scopes.trending'),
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
