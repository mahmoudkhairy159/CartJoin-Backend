<?php

declare(strict_types=1);

namespace Modules\Cms\App\Enums;

/**
 * Rendering hint for a reusable content block (REQ-043-002).
 *
 * Backed by int (tinyInteger) for optimal storage and index performance,
 * matching the project convention.
 *
 * Values: 1 = html, 2 = text, 3 = markdown, 4 = image CTA, 5 = product list.
 */
enum ContentBlockType: int
{
    case HTML = 1;
    case TEXT = 2;
    case MARKDOWN = 3;
    case IMAGE_CTA = 4;
    case PRODUCT_LIST = 5;

    public function label(): string
    {
        return match ($this) {
            self::HTML => __('cms::app.content-blocks.types.html'),
            self::TEXT => __('cms::app.content-blocks.types.text'),
            self::MARKDOWN => __('cms::app.content-blocks.types.markdown'),
            self::IMAGE_CTA => __('cms::app.content-blocks.types.image-cta'),
            self::PRODUCT_LIST => __('cms::app.content-blocks.types.product-list'),
        };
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
