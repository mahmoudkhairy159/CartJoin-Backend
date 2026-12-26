<?php

declare(strict_types=1);

namespace Modules\Cms\App\Repositories;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Validation\ValidationException;
use Modules\BaseModule\App\Repositories\CustomBaseRepository;
use Modules\Category\App\Models\Category;
use Modules\Cms\App\Contracts\NavigationMenuRepositoryInterface;
use Modules\Cms\App\Models\CmsPage;
use Modules\Cms\App\Models\NavigationMenu;
use Modules\Cms\App\Models\NavigationMenuItem;
use Modules\Cms\App\Models\NavigationMenuItemTranslation;
use Modules\Cms\App\Models\NavigationMenuRevision;
use Modules\Product\App\Models\Product;

class NavigationMenuRepository extends CustomBaseRepository implements NavigationMenuRepositoryInterface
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
            ->whereNull('moderation_held_at')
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
            ->withoutActiveScope()
            ->where('tenant_id', $tenantId)
            ->where('location', $location)
            ->when($ignoreId !== null, fn ($q) => $q->where('id', '!=', $ignoreId))
            ->exists();
    }

    public function lockOne(int $id): NavigationMenu
    {
        return $this->applyTenantPredicate($this->model->newQuery())->whereKey($id)->lockForUpdate()->firstOrFail();
    }

    public function revisionsForMenu(NavigationMenu $menu): Builder
    {
        return NavigationMenuRevision::query()
            ->where('tenant_id', $menu->tenant_id)
            ->where('navigation_menu_id', $menu->id);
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
        $existing = $this->itemQuery($menu->id)->with('translations')->get()->keyBy('id');
        $items = array_values($items);
        $parents = $this->parents($items, $existing);
        $originalParents = [];
        $newIds = [];

        foreach ($items as $position => $item) {
            $id = isset($item['id']) ? (int) $item['id'] : null;
            $record = $existing->get($id) ?? new NavigationMenuItem(['navigation_menu_id' => $menu->id]);
            $labels = $item['translations'] ?? [];
            $attributes = array_intersect_key($item, array_flip(['label', 'url', 'entity_type', 'entity_id', 'target', 'is_active']));
            if (isset($attributes['entity_type'])) {
                $attributes['url'] = null;
            } elseif (isset($attributes['url'])) {
                $attributes['entity_type'] = null;
                $attributes['entity_id'] = null;
            }
            $attributes['sort_order'] = $item['sort_order'] ?? $position;
            $attributes['label'] = $item['label'] ?? $labels['en']['label'] ?? $labels['ar']['label'] ?? $record->label;
            $this->persist($record->fill($attributes));

            foreach ($labels as $locale => $translation) {
                if (isset($translation['label'])) {
                    $record->translations()->updateOrCreate(['locale' => $locale], ['label' => $translation['label']]);
                } else {
                    $record->translations()->where('locale', $locale)->delete();
                }
            }
            $originalParents[$position] = $record->parent_id;
            $newIds[$position] = $record->id;
        }

        foreach ($parents as $index => $parent) {
            $nextParent = $parent === null ? null : $newIds[$parent];
            if ((int) $originalParents[$index] !== (int) $nextParent) {
                $this->itemQuery($menu->id)->whereKey($newIds[$index])->update(['parent_id' => $nextParent]);
            }
        }
        $removed = $this->itemQuery($menu->id)->whereNotIn('id', array_values($newIds));
        $this->deleteItemQuery($removed);
    }

    /**
     * Remove every item of a menu, including deactivated ones.
     */
    public function deleteItems(NavigationMenu $menu): void
    {
        $this->deleteItemQuery($this->itemQuery($menu->id));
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

    private function deleteItemQuery($query): void
    {
        $ids = (clone $query)->pluck('id');
        NavigationMenuItemTranslation::query()->whereIn('navigation_menu_item_id', $ids)->delete();
        $query->delete();
    }

    private function parents(array $items, $existing): array
    {
        $byId = [];
        $byClientId = [];
        foreach ($items as $index => $item) {
            if (isset($item['id']) && $existing->has((int) $item['id'])) {
                $byId[(int) $item['id']] = $index;
            }
            if (isset($item['client_id'])) {
                $byClientId[$item['client_id']] = $index;
            }
        }

        $parents = [];
        foreach ($items as $index => $item) {
            $parentReference = $item['parent_client_id'] ?? null;
            if ($parentReference !== null) {
                if (isset($item['parent_id']) || ! array_key_exists($parentReference, $byClientId)) {
                    $this->invalidParent($index, 'parent_client_id');
                }
                $parents[$index] = $byClientId[$parentReference];

                continue;
            }

            $oldParent = $existing->get($item['id'] ?? null)?->parent_id;
            $parentId = array_key_exists('parent_id', $item) ? $item['parent_id'] : $oldParent;
            // A retained child whose parent was removed becomes a root item.
            $parents[$index] = $byId[$parentId] ?? null;
        }

        foreach ($parents as $index => $parent) {
            $seen = [$index => true];
            while ($parent !== null) {
                if (isset($seen[$parent]) || count($seen) >= 3) {
                    $this->invalidParent($index, 'parent_id');
                }
                $seen[$parent] = true;
                $parent = $parents[$parent];
            }
        }

        return $parents;
    }

    private function invalidParent(int $index, string $field): never
    {
        throw ValidationException::withMessages(["items.{$index}.{$field}" => __('cms::app.navigation-menus.invalid-parent')]);
    }

    public function countForExport(array $filters = []): int
    {
        return $this->model->newQuery()->filter($filters)->count();
    }

    public function persist(NavigationMenu|NavigationMenuItem|NavigationMenuRevision $record): void
    {
        if (! $record->save()) {
            throw new \RuntimeException('Required record was not persisted.');
        }
    }

    public function publicPages(int $tenantId): Builder
    {
        return CmsPage::query()->where('tenant_id', $tenantId)->published()->whereNull('moderation_held_at')
            ->with('translations');
    }

    public function publicCategories(int $tenantId, array $ids): Builder
    {
        return Category::withoutActiveScope()->where('tenant_id', $tenantId)->where('is_active', 1)
            ->whereKey($ids)->with('translations');
    }

    public function publicProductSlugs(int $tenantId, array $ids): array
    {
        return Product::query()->where('products.tenant_id', $tenantId)->published()->whereKey($ids)->pluck('slug', 'id')->all();
    }

    public function createRevision(array $attributes): NavigationMenuRevision
    {
        $revision = new NavigationMenuRevision($attributes);
        $this->persist($revision);

        return $revision;
    }
}
