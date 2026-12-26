<?php

declare(strict_types=1);

namespace Modules\Cms\App\Contracts;

use Illuminate\Database\Eloquent\Builder;
use Modules\BaseModule\App\Contracts\CrudRepositoryInterface;
use Modules\Cms\App\Models\NavigationMenu;
use Modules\Cms\App\Models\NavigationMenuItem;
use Modules\Cms\App\Models\NavigationMenuRevision;

interface NavigationMenuRepositoryInterface extends CrudRepositoryInterface
{
    public function getActiveByLocation(int $tenantId, string $location, array $with = []): ?NavigationMenu;

    public function locationExistsForTenant(int $tenantId, string $location, ?int $ignoreId = null): bool;

    public function lockOne(int $id): NavigationMenu;

    public function revisionsForMenu(NavigationMenu $menu): Builder;

    public function syncItems(NavigationMenu $menu, array $items): void;

    public function deleteItems(NavigationMenu $menu): void;

    public function persist(NavigationMenu|NavigationMenuItem|NavigationMenuRevision $record): void;

    public function publicPages(int $tenantId): Builder;

    public function publicCategories(int $tenantId, array $ids): Builder;

    public function publicProductSlugs(int $tenantId, array $ids): array;

    public function createRevision(array $attributes): NavigationMenuRevision;
}
