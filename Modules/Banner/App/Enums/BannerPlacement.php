<?php

declare(strict_types=1);

namespace Modules\Banner\App\Enums;

enum BannerPlacement: int
{
    case HOMEPAGE_HERO = 1;
    case HOMEPAGE_PROMO = 2;
    case CATEGORY_TOP = 3;
    case PRODUCT_PAGE_SIDE = 4;
    case POPUP = 5;
    case SIDEBAR_STICKY = 6;

    public function label(): string
    {
        return match ($this) {
            self::HOMEPAGE_HERO => __('banner::app.banners.placements.homepage_hero'),
            self::HOMEPAGE_PROMO => __('banner::app.banners.placements.homepage_promo'),
            self::CATEGORY_TOP => __('banner::app.banners.placements.category_top'),
            self::PRODUCT_PAGE_SIDE => __('banner::app.banners.placements.product_page_side'),
            self::POPUP => __('banner::app.banners.placements.popup'),
            self::SIDEBAR_STICKY => __('banner::app.banners.placements.sidebar_sticky'),
        };
    }

    /**
     * The machine key used in URLs and config. Kept aligned with the
     * banner.md "Placement Identifiers" registry.
     */
    public function key(): string
    {
        return match ($this) {
            self::HOMEPAGE_HERO => 'homepage_hero',
            self::HOMEPAGE_PROMO => 'homepage_promo',
            self::CATEGORY_TOP => 'category_top',
            self::PRODUCT_PAGE_SIDE => 'product_page_side',
            self::POPUP => 'popup',
            self::SIDEBAR_STICKY => 'sidebar_sticky',
        };
    }

    /**
     * Resolve a case from its machine key. Returns null when the key is
     * unknown so callers can map invalid placements to a 404.
     */
    public static function fromKey(?string $key): ?self
    {
        return match ($key) {
            'homepage_hero' => self::HOMEPAGE_HERO,
            'homepage_promo' => self::HOMEPAGE_PROMO,
            'category_top' => self::CATEGORY_TOP,
            'product_page_side' => self::PRODUCT_PAGE_SIDE,
            'popup' => self::POPUP,
            'sidebar_sticky' => self::SIDEBAR_STICKY,
            default => null,
        };
    }

    public static function values(): array
    {
        return self::getValues();
    }

    public static function labels(): array
    {
        return array_map(fn ($case) => $case->label(), self::cases());
    }

    /**
     * All valid placement machine keys — handy for route binding and config.
     */
    public static function keys(): array
    {
        return array_map(fn ($case) => $case->key(), self::cases());
    }

    /**
     * Get all enum values as an array.
     */
    public static function getValues(): array
    {
        return array_column(self::cases(), 'value');
    }

    /**
     * Get all enum names as an array.
     */
    public static function getNames(): array
    {
        return array_column(self::cases(), 'name');
    }

    /**
     * Get all enum cases as [name => value] pairs.
     */
    public static function toArray(): array
    {
        return array_combine(
            array_column(self::cases(), 'name'),
            array_column(self::cases(), 'value')
        );
    }

    /**
     * Check if a value is a valid BannerPlacement value.
     */
    public static function isValidValue(int|string $value): bool
    {
        return in_array((int) $value, self::getValues(), true);
    }

    /**
     * Check if a name is a valid BannerPlacement name.
     */
    public static function isValidName(string $name): bool
    {
        return in_array($name, self::getNames(), true);
    }
}
