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
        ]);
    }
}
