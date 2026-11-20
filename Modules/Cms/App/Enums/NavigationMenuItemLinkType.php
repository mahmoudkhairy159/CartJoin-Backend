<?php

declare(strict_types=1);

namespace Modules\Cms\App\Enums;

use Modules\Category\App\Models\Category;
use Modules\Cms\App\Models\CmsPage;
use Modules\Product\App\Models\Product;

/**
 * Link target kind of a navigation menu item (REQ-043-003).
 *
 * Backed by int (tinyInteger) for optimal storage and index performance,
 * matching the project convention.
 *
 * `navigation_menu_items` stores a loose (entity_type, entity_id) pair plus a
 * free-form `url`. This enum is the whitelist for `entity_type` — items whose
 * `entity_type` is null are external (a `url`) or plain non-linking labels.
 *
 * Values: 1 = cms_page, 2 = category, 3 = external, 4 = none, 5 = product.
 */
enum NavigationMenuItemLinkType: int
{
    case CMS_PAGE = 1;
    case CATEGORY = 2;
    case EXTERNAL = 3;
    case NONE = 4;
    case PRODUCT = 5;

    public function label(): string
    {
        return match ($this) {
            self::CMS_PAGE => __('cms::app.navigation-menus.link-types.cms_page'),
            self::CATEGORY => __('cms::app.navigation-menus.link-types.category'),
            self::EXTERNAL => __('cms::app.navigation-menus.link-types.external'),
            self::NONE => __('cms::app.navigation-menus.link-types.none'),
            self::PRODUCT => __('cms::app.navigation-menus.link-types.product'),
        };
    }

    /**
     * Model class backing an entity-linked item, or null when the item is not
     * entity-linked (external URL / plain label).
     *
     * @return class-string|null
     */
    public function modelClass(): ?string
    {
        return match ($this) {
            self::CMS_PAGE => CmsPage::class,
            self::CATEGORY => Category::class,
            self::PRODUCT => Product::class,
            self::EXTERNAL, self::NONE => null,
        };
    }

    /**
     * The `entity_type` values a stored item may legitimately carry.
     * `external`/`none` are derived at read time, never persisted.
     *
     * @return array<int, int>
     */
    public static function storableEntityTypes(): array
    {
        return [self::CMS_PAGE->value, self::CATEGORY->value, self::PRODUCT->value];
    }

    /**
     * Derive the link type of a persisted item from its columns.
     */
    public static function resolveFor(int|string|null $entityType, ?string $url): self
    {
        if ($entityType !== null && self::isValidValue((int) $entityType)) {
            return self::from((int) $entityType);
        }

        return $url !== null && $url !== '' ? self::EXTERNAL : self::NONE;
    }

    /**
     * @return array<int, int>
     */
    public static function getValues(): array
    {
        return array_column(self::cases(), 'value');
    }

    /**
     * @return array<int, string>
     */
    public static function getNames(): array
    {
        return array_column(self::cases(), 'name');
    }

    /**
     * @return array<string, int>
     */
    public static function toArray(): array
    {
        return array_combine(
            array_column(self::cases(), 'name'),
            array_column(self::cases(), 'value')
        );
    }

    public static function isValidValue(int|string $value): bool
    {
        return in_array((int) $value, self::getValues(), true);
    }

    public static function isValidName(string $name): bool
    {
        return in_array($name, self::getNames(), true);
    }

    /**
     * @return array<int, string>
     */
    public static function labels(): array
    {
        return array_map(fn (self $case) => $case->label(), self::cases());
    }
}
