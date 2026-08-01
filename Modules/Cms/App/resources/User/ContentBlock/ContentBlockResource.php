<?php

declare(strict_types=1);

namespace Modules\Cms\App\resources\User\ContentBlock;

use Modules\Cms\App\resources\BaseContentBlockResource;

/**
 * Public storefront view — serialises only the locale the guest asked for,
 * without the full per-locale translations bundle.
 */
class ContentBlockResource extends BaseContentBlockResource {}
