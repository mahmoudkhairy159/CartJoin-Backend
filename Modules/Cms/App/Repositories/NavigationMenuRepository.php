<?php

declare(strict_types=1);

namespace Modules\Cms\App\Repositories;

use Modules\BaseModule\App\Repositories\CustomBaseRepository;
use Modules\Cms\App\Models\NavigationMenu;
use Modules\Cms\App\Models\NavigationMenuItem;

class NavigationMenuRepository extends CustomBaseRepository
{
    public function model(): string
    {
        return NavigationMenu::class;
    }

    /** Menus hold structure and labels, never uploads. */
    public function fileFields(): array
    {
        return [];
    }

    /**
     * An active menu of a tenant, addressed by its `location` key
     * (e.g. "header", "footer"). Items come back pre-ordered by the relation.
     *
     * Item activity is constrained here rather than left to the model's
     * global ActiveScope, which is guard-conditional: a tenant-admin or
     * platform-admin token sent to the guard-free storefront route would
     * otherwise load deactivated items and cache them under the shared
     * public cache key, serving them to every subsequent guest.
     */
    public function getActiveByLocation(int $tenantId, string $location, array $with = []): ?NavigationMenu
    {
        return $this->model
            ->newQuery()
            ->where('tenant_id', $tenantId)
            ->where('location', $location)
            ->where('is_active', 1)
            ->with($this->activeItemsOnly($with))
            ->first();
    }

    /**
     * Rewrite an `items` entry in an eager-load list into a constrained one.
     *
     * @param  array<int, string>  $with
     * @return array<int|string, mixed>
     */
    protected function activeItemsOnly(array $with): array
    {
        $constrained = [];

        foreach ($with as $relation) {
            if ($relation === 'items') {
                $constrained['items'] = fn ($query) => $query->where('is_active', 1);

                continue;
            }

            $constrained[] = $relation;
        }

        return $constrained;
    }

    /**
     * Whether a location key is already used within a tenant. The table has a
     * unique (tenant_id, location) index; this check turns the would-be
     * database error into a 422.
     */
    public function locationExistsForTenant(int $tenantId, string $location, ?int $ignoreId = null): bool
    {
        return $this->model
            ->newQuery()
            ->where('tenant_id', $tenantId)
            ->where('location', $location)
            ->when($ignoreId !== null, fn ($q) => $q->where('id', '!=', $ignoreId))
            ->exists();
    }

    /**
     * Replace a menu's items with the supplied set.
     *
     * Entries carrying an `id` that belongs to this menu are updated, unknown
     * ids are ignored (never adopted from another menu), everything else is
     * created, and any pre-existing item absent from the payload is deleted.
     * `parent_id` is only kept when it points at an item of the same menu.
     *
     * @param  array<int, array<string, mixed>>  $items
     */
    public function syncItems(NavigationMenu $menu, array $items): void
    {
        $existing = $this->itemQuery($menu->id)->get()->keyBy('id');
        $keptIds = [];

        foreach (array_values($items) as $position => $item) {
            $item['sort_order'] = $item['sort_order'] ?? $position;

            $id = isset($item['id']) ? (int) $item['id'] : null;
            unset($item['id']);

            if ($id !== null && $existing->has($id)) {
                $model = $existing->get($id);
                // Menu editing is single-label: a renamed item must not keep
                // showing its old per-locale labels over the tenant's edit.
                if (array_key_exists('label', $item) && $item['label'] !== $model->label) {
                    $model->translations()->delete();
                }
                $model->update($item);
                $keptIds[] = $id;

                continue;
            }

            $item['navigation_menu_id'] = $menu->id;
            $keptIds[] = NavigationMenuItem::create($item)->id;
        }

        $survivors = $keptIds ?: [0];

        $this->itemQuery($menu->id)->whereNotIn('id', $survivors)->delete();

        // Drop parent links that point outside this menu's surviving items.
        $this->itemQuery($menu->id)
            ->whereNotNull('parent_id')
            ->whereNotIn('parent_id', $survivors)
            ->update(['parent_id' => null]);
    }

    /**
     * Remove every item of a menu, including deactivated ones.
     */
    public function deleteItems(NavigationMenu $menu): void
    {
        $this->itemQuery($menu->id)->delete();
    }

    /**
     * Unordered, unscoped query over a menu's items.
     *
     * Deliberately not `$menu->items()`: that relation carries an ORDER BY for
     * rendering, which is invalid in a DELETE, and the model's active scope
     * would hide deactivated items from a sync that must see all of them.
     */
    protected function itemQuery(int $menuId)
    {
        return NavigationMenuItem::withoutActiveScope()
            ->where('navigation_menu_id', $menuId);
    }

    public function countForExport(array $filters = []): int
    {
        return $this->model->newQuery()->filter($filters)->count();
    }
}
