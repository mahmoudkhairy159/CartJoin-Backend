<?php

declare(strict_types=1);

namespace Modules\Cms\App\resources\User\NavigationMenu;

use Modules\Cms\App\resources\BaseNavigationMenuResource;

/**
 * Public storefront view — serialises only the locale the guest asked for,
 * without the full per-locale translations bundle.
 */
class NavigationMenuResource extends BaseNavigationMenuResource {}
