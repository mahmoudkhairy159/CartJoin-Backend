<?php

declare(strict_types=1);

namespace Modules\Cms\App\Contracts;

use Illuminate\Database\Eloquent\Builder;
use Modules\BaseModule\App\Contracts\CrudRepositoryInterface;
use Modules\Cms\App\Models\NavigationMenu;

interface NavigationMenuRepositoryInterface extends CrudRepositoryInterface
{
    public function getActiveByLocation(int $tenantId, string $location, array $with = []): ?NavigationMenu;

    public function locationExistsForTenant(int $tenantId, string $location, ?int $ignoreId = null): bool;

    public function lockOne(int $id): NavigationMenu;

    public function revisionsForMenu(NavigationMenu $menu): Builder;

    public function syncItems(NavigationMenu $menu, array $items): void;

    public function deleteItems(NavigationMenu $menu): void;
}
