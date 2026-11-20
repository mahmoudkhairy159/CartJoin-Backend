<?php

declare(strict_types=1);

namespace Modules\Cms\App\Services;

use App\Traits\CacheTrait;
use App\Types\CacheKeysType;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Modules\BaseModule\App\Repositories\CustomBaseRepository;
use Modules\BaseModule\App\Services\BaseService;
use Modules\Category\App\Models\Category;
use Modules\Cms\App\Contracts\NavigationMenuServiceInterface;
use Modules\Cms\App\Enums\NavigationMenuItemLinkType;
use Modules\Cms\App\Models\CmsPage;
use Modules\Cms\App\Models\NavigationMenu;
use Modules\Cms\App\Models\NavigationMenuItem;
use Modules\Cms\App\Repositories\NavigationMenuRepository;
use Modules\Cms\App\Traits\StampsTenantContext;

/**
 * Menus are rendered on every storefront page, so location lookups are cached
 * per tenant+location and invalidated on every write.
 */
class NavigationMenuService extends BaseService implements NavigationMenuServiceInterface
{
    use CacheTrait;
    use StampsTenantContext;

    public const CACHE_TTL_MINUTES = 10;

    public const DEFAULT_RELATIONS = ['translations', 'items', 'items.translations'];

    public function __construct(
        protected NavigationMenuRepository $navigationMenuRepository
    ) {}

    protected function getRepository(): CustomBaseRepository
    {
        return $this->navigationMenuRepository;
    }

    /**
     * Create a menu and, when supplied, its items — in one transaction, so a
     * menu is never persisted with a half-written item set.
     */
    public function createOne(array $data): Model
    {
        $data = $this->stampTenantId($data);
        $items = $this->pullItems($data);

        return DB::transaction(function () use ($data, $items) {
            /** @var NavigationMenu $menu */
            $menu = parent::createOne($data);

            if ($items !== null) {
                $this->navigationMenuRepository->syncItems($menu, $items);
            }

            $this->clearNavigationMenuCache((int) $menu->tenant_id, (string) $menu->location);

            return $menu;
        });
    }

    /**
     * Update a menu. `items` is a full replacement of the item set when
     * present, and is left untouched when the key is absent — so a caller can
     * rename a menu without having to resend its whole structure.
     */
    public function updateOne(array $data, int $id): bool
    {
        unset($data['tenant_id']);

        $items = $this->pullItems($data);

        $menu = $this->findOneById($id);
        $tenantId = (int) $menu->tenant_id;
        $previousLocation = (string) $menu->location;

        return DB::transaction(function () use ($data, $id, $items, $menu, $tenantId, $previousLocation) {
            // An items-only payload leaves nothing for the base update to do;
            // the repository would report failure, so skip it in that case.
            $updated = $data === [] ? true : parent::updateOne($data, $id);

            if ($items !== null) {
                $this->navigationMenuRepository->syncItems($menu, $items);
            }

            // Both locations: the update may have moved the menu, and the old
            // entry would otherwise keep serving it until its TTL expired.
            $this->clearNavigationMenuCache($tenantId, $previousLocation);
            $newLocation = $data['location'] ?? $previousLocation;
            $this->clearNavigationMenuCache($tenantId, $newLocation);

            return $updated;
        });
    }

    /**
     * Delete a menu together with its items.
     *
     * The items are removed explicitly rather than left to the table's
     * ON DELETE CASCADE: foreign keys are not enforced in every environment
     * (the test suite runs SQLite with `DB_FOREIGN_KEYS=false`), and orphaned
     * items would silently accumulate wherever they are off.
     */
    public function deleteOne(int $id): bool
    {
        $menu = $this->findOneById($id);
        $tenantId = (int) $menu->tenant_id;
        $location = (string) $menu->location;

        $deleted = DB::transaction(function () use ($menu, $id) {
            $this->navigationMenuRepository->deleteItems($menu);

            return parent::deleteOne($id);
        });

        if ($deleted) {
            $this->clearNavigationMenuCache($tenantId, $location);
        }

        return $deleted;
    }

    public function toggleIsActive(int $id): bool
    {
        $menu = $this->findOneById($id);

        $toggled = (bool) $menu->update(['is_active' => $menu->is_active ? 0 : 1]);

        if ($toggled) {
            $this->clearNavigationMenuCache((int) $menu->tenant_id, (string) $menu->location);
        }

        return $toggled;
    }

    public function findActiveByLocation(int $tenantId, string $location): ?NavigationMenu
    {
        $cacheKey = CacheKeysType::cmsNavigationMenuCacheKey($tenantId, $location);

        $menu = $this->setCache(
            $cacheKey,
            fn () => $this->navigationMenuRepository->getActiveByLocation(
                $tenantId,
                $location,
                self::DEFAULT_RELATIONS,
            ),
            now()->addMinutes(self::CACHE_TTL_MINUTES),
        );

        return $menu === null ? null : $this->resolveItemTargets($menu);
    }

    /**
     * Resolve every item's link target in two batched queries (one per linked
     * entity type) rather than one lookup per item, and attach the result as
     * a transient `resolved_target` attribute for the resources to read.
     *
     * An item pointing at an entity that has since been deleted resolves to
     * null — the menu still renders, minus a broken link.
     */
    public function resolveItemTargets(NavigationMenu $menu): NavigationMenu
    {
        $items = $menu->relationLoaded('items') ? $menu->items : $menu->items()->with('translations')->get();

        $slugsByType = $this->resolveEntitySlugs($items, (int) $menu->tenant_id);

        foreach ($items as $item) {
            $type = $item->linkType();

            $item->setAttribute('link_type', $type->value);
            $item->setAttribute('resolved_target', match ($type) {
                NavigationMenuItemLinkType::EXTERNAL => $item->url,
                NavigationMenuItemLinkType::NONE => null,
                default => $slugsByType[$type->value][(int) $item->entity_id] ?? null,
            });
        }

        return $menu;
    }

    /**
     * Slug lookup tables keyed by link type, then entity id.
     *
     * Resolution is confined to the menu's own tenant. Write-time validation
     * already rejects foreign link targets, but an id can go stale — a page
     * deleted and its id reused, or a row predating that validation — and
     * without this constraint the public menu endpoint would happily render
     * another tenant's slug (Principle I). A foreign id resolves to null, so
     * the menu still renders minus that link.
     *
     * @param  iterable<int, NavigationMenuItem>  $items
     * @return array<int, array<int, string|null>>
     */
    protected function resolveEntitySlugs(iterable $items, int $tenantId): array
    {
        $idsByType = [];

        foreach ($items as $item) {
            $type = $item->linkType();

            if ($item->entity_id !== null && $type->modelClass() !== null) {
                $idsByType[$type->value][] = (int) $item->entity_id;
            }
        }

        $slugs = [];

        foreach ($idsByType as $typeValue => $ids) {
            $slugs[$typeValue] = match ($typeValue) {
                NavigationMenuItemLinkType::CMS_PAGE->value => CmsPage::query()
                    ->where('tenant_id', $tenantId)
                    ->whereIn('id', $ids)
                    ->pluck('slug', 'id')
                    ->all(),
                // is_active is asserted explicitly rather than left to the
                // model's guard-conditional ActiveScope, so a menu resolves
                // the same way for a guest and for the management UI.
                NavigationMenuItemLinkType::CATEGORY->value => Category::withoutActiveScope()
                    ->where('tenant_id', $tenantId)
                    ->where('is_active', 1)
                    ->whereIn('id', $ids)
                    ->get()
                    ->mapWithKeys(fn (Category $category) => [$category->id => $category->slug])
                    ->all(),
                default => [],
            };
        }

        return $slugs;
    }

    public function clearNavigationMenuCache(int $tenantId, ?string $location = null): void
    {
        if ($location !== null && $location !== '') {
            $this->deleteCache(CacheKeysType::cmsNavigationMenuCacheKey($tenantId, $location));

            return;
        }

        $locations = NavigationMenu::withoutActiveScope()
            ->where('tenant_id', $tenantId)
            ->pluck('location')
            ->all();

        $cacheKeys = array_map(
            fn (string $liveLocation) => CacheKeysType::cmsNavigationMenuCacheKey($tenantId, $liveLocation),
            $locations,
        );

        $this->deleteCaches($cacheKeys);
    }

    /**
     * Extract the nested `items` payload, distinguishing "not supplied"
     * (null → leave items alone) from "supplied empty" (→ clear all items).
     *
     * @param  array<string, mixed>  $data
     * @return array<int, array<string, mixed>>|null
     */
    protected function pullItems(array &$data): ?array
    {
        if (! array_key_exists('items', $data)) {
            return null;
        }

        $items = $data['items'];
        unset($data['items']);

        return is_array($items) ? $items : [];
    }
}
