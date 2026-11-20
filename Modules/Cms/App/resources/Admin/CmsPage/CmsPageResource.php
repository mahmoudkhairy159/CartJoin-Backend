<?php

declare(strict_types=1);

namespace Modules\Cms\App\resources\Admin\CmsPage;

use Modules\Cms\App\resources\Tenant\CmsPage\CmsPageResource as TenantCmsPageResource;

/**
 * Management view — carries the full per-locale translations bundle so an
 * admin UI can edit every locale, not only the current request locale.
 */
class CmsPageResource extends TenantCmsPageResource {}
