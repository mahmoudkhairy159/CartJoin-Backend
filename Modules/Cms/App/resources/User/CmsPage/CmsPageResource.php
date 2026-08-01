<?php

declare(strict_types=1);

namespace Modules\Cms\App\resources\User\CmsPage;

use Modules\Cms\App\resources\BaseCmsPageResource;

/**
 * Public storefront view — serialises only the locale the guest asked for,
 * without the full per-locale translations bundle.
 */
class CmsPageResource extends BaseCmsPageResource {}
