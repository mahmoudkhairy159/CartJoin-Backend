<?php

declare(strict_types=1);

namespace Modules\Cms\App\Enums;

/**
 * Lifecycle of a CMS page (REQ-043-001).
 *
 * Backed by int (tinyInteger) for optimal storage and index performance,
 * matching the project convention established by BannerPlacement,
 * ProductStatus, ContactMessageStatus, and 26+ other int-backed enums.
 *
 * Values: 1 = draft, 2 = published, 3 = archived.
 */
enum CmsPageStatus: int
{
    case DRAFT = 1;
    case PUBLISHED = 2;
    case ARCHIVED = 3;

    public function label(): string
    {
        return match ($this) {
            self::DRAFT => __('cms::app.cms-pages.statuses.draft'),
            self::PUBLISHED => __('cms::app.cms-pages.statuses.published'),
            self::ARCHIVED => __('cms::app.cms-pages.statuses.archived'),
        };
    }

    /**
     * Statuses this one may transition to.
     *
     * Per `specs/043-cms/data-model.md`: draft → published → archived.
     * `archived → draft` is additionally allowed as a restore path so that
     * content force-archived by platform moderation (REQ-043-005) is not
     * permanently unrecoverable — the tenant revises the draft and republishes
     * rather than losing the record.
     *
     * @return array<int, self>
     */
    public function allowedTransitions(): array
    {
        return match ($this) {
            self::DRAFT => [self::PUBLISHED, self::ARCHIVED],
            self::PUBLISHED => [self::ARCHIVED],
            self::ARCHIVED => [self::DRAFT],
        };
    }

    public function canTransitionTo(self $target): bool
    {
        return in_array($target, $this->allowedTransitions(), true);
    }

    /**
     * Only published pages are exposed on the guest storefront surface.
     */
    public function isPubliclyVisible(): bool
    {
        return $this === self::PUBLISHED;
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
