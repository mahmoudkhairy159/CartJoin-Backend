<?php

declare(strict_types=1);

namespace Modules\Seo\App\Enums;

// Int-backed and 1-indexed (project convention: 0 is never an enum value).
// Persisted as tinyInteger on `seo_meta_overrides.entity_type`. Replaces the
// previous database-native enum column — Constitution Principle III requires
// closed-set fields to be tinyInteger, never native enum.
//
// Each value maps to a backing content model (see SeoStructuredDataService):
//   PRODUCT  -> Modules\Product\App\Models\Product
//   CATEGORY -> Modules\Category\App\Models\Category
//   PAGE     -> Modules\Cms\App\Models\CmsPage
//   BRAND    -> Modules\Brand\App\Models\Brand
enum SeoEntityType: int
{
    case PRODUCT = 1;
    case CATEGORY = 2;
    case PAGE = 3;
    case BRAND = 4;

    public function label(): string
    {
        return match ($this) {
            self::PRODUCT => __('seo::app.entity-type.product'),
            self::CATEGORY => __('seo::app.entity-type.category'),
            self::PAGE => __('seo::app.entity-type.page'),
            self::BRAND => __('seo::app.entity-type.brand'),
        };
    }

    /**
     * The lower-case string key used in routes and the JSON-LD sitemap type
     * segment (`sitemap-{slug}.xml`). Kept in sync with the route pattern.
     */
    public function slug(): string
    {
        return match ($this) {
            self::PRODUCT => 'product',
            self::CATEGORY => 'category',
            self::PAGE => 'page',
            self::BRAND => 'brand',
        };
    }

    public static function fromSlug(string $slug): ?self
    {
        return match ($slug) {
            'product' => self::PRODUCT,
            'category' => self::CATEGORY,
            'page' => self::PAGE,
            'brand' => self::BRAND,
            default => null,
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
        if (! is_numeric($value)) {
            return false;
        }

        return in_array((int) $value, self::getValues(), true);
    }

    public static function isValidName(string $name): bool
    {
        return in_array($name, self::getNames(), true);
    }

    public static function values(): array
    {
        return self::getValues();
    }

    public static function labels(): array
    {
        return array_map(fn (self $case) => $case->label(), self::cases());
    }
}
