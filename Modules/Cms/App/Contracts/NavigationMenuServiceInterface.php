<?php

declare(strict_types=1);

namespace Modules\Cms\App\Contracts;

use Modules\BaseModule\App\Contracts\BaseServiceInterface;
use Modules\Cms\App\Models\NavigationMenu;

interface NavigationMenuServiceInterface extends BaseServiceInterface
{
    /**
     * Active menu of a tenant by location key, with ordered items whose link
     * targets have been resolved (REQ-043-003). Null when absent or inactive.
     */
    public function findActiveByLocation(int $tenantId, string $location): ?NavigationMenu;

    /**
     * Attach the resolved link target of every item on a loaded menu, so
     * resources can serialise them without an N+1 lookup per item.
     */
    public function resolveItemTargets(NavigationMenu $menu): NavigationMenu;

    /**
     * Invalidate a tenant's cached menus — one location, or all of them.
     */
    public function clearNavigationMenuCache(int $tenantId, ?string $location = null): void;

    /**
     * Toggle the is_active flag of a menu.
     */
    public function toggleIsActive(int $id): bool;

    public function publish(int $id, int $expectedRevision): void;

    public function revisions(int $id): array;

    public function restoreRevision(int $id, int $revisionId, int $expectedRevision): void;

    public function moderate(int $id, ?string $reason = null): void;

    public function release(int $id, ?string $reason = null): void;
}
