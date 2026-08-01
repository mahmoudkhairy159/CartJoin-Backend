<?php

declare(strict_types=1);

namespace Modules\Cms\App\resources\Tenant\CmsPage;

use Modules\Cms\App\resources\BaseCmsPageResource;

/**
 * Management view — carries the full per-locale translations bundle so an
 * admin UI can edit every locale, not only the current request locale.
 */
class CmsPageResource extends BaseCmsPageResource
{
    public function toArray($request): array
    {
        return array_merge(parent::toArray($request), [
            'translations' => $this->getTranslationsArray(),
        ]);
    }
}
