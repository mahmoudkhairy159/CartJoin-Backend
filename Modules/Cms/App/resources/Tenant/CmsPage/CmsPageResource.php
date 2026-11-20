<?php

declare(strict_types=1);

namespace Modules\Cms\App\resources\Tenant\CmsPage;

use Modules\Cms\App\resources\BaseCmsPageResource;
use Modules\Cms\App\Support\CmsContent;
use Modules\Cms\App\Support\CmsEditorialTimezone;

/**
 * Management view — carries the full per-locale translations bundle so an
 * admin UI can edit every locale, not only the current request locale.
 */
class CmsPageResource extends BaseCmsPageResource
{
    public function toArray($request): array
    {
        $page = $this->resource;
        $hasUnpublishedChanges = $page->hasUnpublishedChanges();
        $snapshot = $page->workingRevision?->snapshot;
        if ($snapshot !== null) {
            $this->resource = $page->withSnapshot($snapshot);
        }

        $data = parent::toArray($request);
        $translations = array_map(static function (array $translation): array {
            $translation['content'] = app(CmsContent::class)->html($translation['content'] ?? null);

            return $translation;
        }, $this->resource->translatedFields());

        return array_merge($data, [
            'translations' => $translations,
            'revision' => $page->revision,
            'published_revision' => $page->published_revision,
            'has_unpublished_changes' => $hasUnpublishedChanges,
            'editor_timezone' => app(CmsEditorialTimezone::class)->name((int) $page->tenant_id),
            'scheduled_at' => $page->scheduled_at?->toIso8601String(),
            'scheduled_revision' => $page->scheduled_revision,
            'schedule_error' => $page->schedule_error,
            'moderation_held_at' => $page->moderation_held_at?->toIso8601String(),
            'moderation_reason' => $page->moderation_reason,
            'block_placements' => array_map(fn (array $placement): array => [
                'block_id' => (int) $placement['block_id'],
                'sort_order' => (int) $placement['sort_order'],
            ], $this->resource->blocks ?? []),
        ]);
    }
}
