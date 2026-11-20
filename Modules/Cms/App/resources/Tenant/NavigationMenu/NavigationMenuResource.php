<?php

declare(strict_types=1);

namespace Modules\Cms\App\resources\Tenant\NavigationMenu;

use Modules\Cms\App\resources\BaseNavigationMenuResource;

/**
 * Management view — carries the full per-locale translations bundle so an
 * admin UI can edit every locale, not only the current request locale.
 */
class NavigationMenuResource extends BaseNavigationMenuResource
{
    public function toArray($request): array
    {
        return array_merge(parent::toArray($request), [
            'translations' => $this->getTranslationsArray(),
            'revision' => $this->revision,
            'published_revision_id' => $this->published_revision_id,
            'published_revision' => $this->publishedRevision?->revision,
            'has_unpublished_changes' => (int) $this->revision !== (int) $this->publishedRevision?->revision,
            'moderation_held_at' => $this->moderation_held_at?->toISO8601String(),
            'moderation_reason' => $this->moderation_reason,
        ]);
    }
}
