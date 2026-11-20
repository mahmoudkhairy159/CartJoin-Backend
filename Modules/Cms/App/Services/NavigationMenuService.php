<?php

declare(strict_types=1);

namespace Modules\Cms\App\Services;

use App\Scopes\ActiveScope;
use App\Traits\CacheTrait;
use App\Types\CacheKeysType;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\BaseModule\App\Repositories\CustomBaseRepository;
use Modules\BaseModule\App\Services\BaseService;
use Modules\Category\App\Models\Category;
use Modules\Cms\App\Contracts\NavigationMenuServiceInterface;
use Modules\Cms\App\Enums\NavigationMenuItemLinkType;
use Modules\Cms\App\Models\CmsPage;
use Modules\Cms\App\Models\NavigationMenu;
use Modules\Cms\App\Models\NavigationMenuItem;
use Modules\Cms\App\Models\NavigationMenuItemTranslation;
use Modules\Cms\App\Models\NavigationMenuRevision;
use Modules\Cms\App\Models\NavigationMenuTranslation;
use Modules\Cms\App\Repositories\NavigationMenuRepository;
use Modules\Cms\App\Support\CmsContent;
use Modules\Cms\App\Support\CmsPageSlug;
use Modules\Cms\App\Support\CmsPublication;
use Modules\Cms\App\Traits\StampsTenantContext;
use Modules\Product\App\Models\Product;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

class NavigationMenuService extends BaseService implements NavigationMenuServiceInterface
{
    use CacheTrait;
    use StampsTenantContext;

    public const DEFAULT_RELATIONS = ['translations', 'items.translations', 'publishedRevision'];

    private const CACHE_TTL_MINUTES = 10;

    private const PUBLIC_RELATIONS = ['translations', 'items', 'items.translations', 'publishedRevision'];

    private const LEGACY_PAGE_LINKS = [
        '/pages/about-us' => 'about-us',
        '/pages/privacy-policy' => 'privacy-policy',
        '/pages/terms-of-service' => 'terms-of-service',
    ];

    public function __construct(
        protected NavigationMenuRepository $navigationMenuRepository,
        private CmsPublication $publication,
        private CmsContent $content,
    ) {}

    protected function getRepository(): CustomBaseRepository
    {
        return $this->navigationMenuRepository;
    }

    public function createOne(array $data): Model
    {
        $data = $this->stampTenantId($data);
        $items = $this->pullItems($data);

        return DB::transaction(function () use ($data, $items): NavigationMenu {
            $menu = parent::createOne($data)->refresh();
            if ($items !== null) {
                $this->navigationMenuRepository->syncItems($menu, $items);
            }
            $revision = $this->recordRevision($menu);
            if ($menu->is_active) {
                $menu->forceFill(['published_revision_id' => $revision->id])->save();
            }
            $this->publication->changed($menu, 'menu.created', ['revision' => $menu->revision]);

            return $menu;
        }, attempts: 3);
    }

    public function updateOne(array $data, int $id): bool
    {
        $items = $this->pullItems($data);
        $expected = $data['revision'] ?? null;
        unset($data['tenant_id'], $data['revision']);

        return DB::transaction(function () use ($data, $items, $expected, $id): bool {
            $menu = $this->navigationMenuRepository->lockOne($id);
            $wasActive = (bool) $menu->is_active;
            $previousLocation = $menu->location;
            if (($data['location'] ?? $menu->location) !== $menu->location) {
                $this->publication->assertNotHeld($menu);
            }
            if ($expected !== null) {
                $this->assertRevision($menu, (int) $expected);
                if ($items === null && array_keys($data) === ['is_active'] && (int) $data['is_active'] === 0) {
                    $this->unpublishLocked($menu);

                    return true;
                }
                if ($menu->is_active && ($data['location'] ?? $menu->location) !== $menu->location) {
                    throw ValidationException::withMessages(['location' => __('cms::app.publication.published-menu-location')]);
                }
                $this->preserveLegacyPublication($menu);
                if ((int) ($data['is_active'] ?? 1) === 1) {
                    unset($data['is_active']);
                }
            } elseif ((int) ($data['is_active'] ?? $menu->is_active) === 1) {
                $this->publication->assertNotHeld($menu);
            }

            if ($data !== []) {
                $menu->update($data);
            }
            if ($items !== null) {
                $this->navigationMenuRepository->syncItems($menu, $items);
            }
            $revision = $this->recordRevision($menu);
            if ($expected === null && $menu->is_active) {
                $menu->forceFill(['published_revision_id' => $revision->id])->save();
            }
            $this->publication->changed(
                $menu,
                'menu.updated',
                ['revision' => $menu->revision],
                invalidate: $wasActive !== (bool) $menu->is_active
                    || ($expected === null && $wasActive)
                    || $previousLocation !== $menu->location,
            );

            return true;
        }, attempts: 3);
    }

    public function deleteOne(int $id): bool
    {
        return DB::transaction(function () use ($id): bool {
            $menu = $this->navigationMenuRepository->lockOne($id);
            $this->publication->assertNotHeld($menu);
            $this->navigationMenuRepository->deleteItems($menu);
            $this->navigationMenuRepository->revisionsForMenu($menu)->delete();
            $deleted = parent::deleteOne($id);
            if ($deleted) {
                $this->publication->changed($menu, 'menu.deleted');
            }

            return $deleted;
        }, attempts: 3);
    }

    public function toggleIsActive(int $id): bool
    {
        return DB::transaction(function () use ($id): bool {
            $menu = $this->navigationMenuRepository->lockOne($id);
            if ($menu->is_active) {
                $this->unpublishLocked($menu);
            } else {
                $this->publishLocked($menu);
            }

            return true;
        }, attempts: 3);
    }

    public function publish(int $id, int $expectedRevision): void
    {
        DB::transaction(function () use ($id, $expectedRevision): void {
            $menu = $this->navigationMenuRepository->lockOne($id);
            $this->assertRevision($menu, $expectedRevision);
            $this->publishLocked($menu);
        }, attempts: 3);
    }

    public function revisions(int $id): array
    {
        return $this->navigationMenuRepository->revisionsForMenu($this->findOneById($id))
            ->latest('revision')->limit(50)->get(['id', 'revision', 'payload', 'created_at'])->all();
    }

    public function restoreRevision(int $id, int $revisionId, int $expectedRevision): void
    {
        DB::transaction(function () use ($id, $revisionId, $expectedRevision): void {
            $menu = $this->navigationMenuRepository->lockOne($id);
            $this->assertRevision($menu, $expectedRevision);
            $this->preserveLegacyPublication($menu);
            $restored = $this->navigationMenuRepository->revisionsForMenu($menu)->findOrFail($revisionId);
            $items = collect($restored->payload['items'])->map(function (array $item): array {
                $item['client_id'] = 'item-'.$item['id'];
                if ($item['parent_id'] !== null) {
                    $item['parent_client_id'] = 'item-'.$item['parent_id'];
                }
                unset($item['id'], $item['parent_id']);

                return $item;
            })->all();
            $menu->fill($restored->payload['translations'])->save();
            $this->navigationMenuRepository->syncItems($menu, $items);
            $this->recordRevision($menu);
            $this->publication->changed($menu, 'menu.restored', ['from_revision' => $restored->revision], invalidate: false);
        }, attempts: 3);
    }

    public function moderate(int $id, ?string $reason = null): void
    {
        $this->publication->hold($this->findOneById($id), $reason);
    }

    public function release(int $id, ?string $reason = null): void
    {
        $this->publication->release($this->findOneById($id), $reason);
    }

    public function findActiveByLocation(int $tenantId, string $location): ?NavigationMenu
    {
        $menu = $this->setCache(
            $this->publicKey($tenantId, $location),
            fn () => $this->navigationMenuRepository->getActiveByLocation($tenantId, $location, self::PUBLIC_RELATIONS)
                ?? ($location === 'header' && ! $this->navigationMenuRepository->locationExistsForTenant($tenantId, 'header')
                    ? $this->navigationMenuRepository->getActiveByLocation($tenantId, 'main-menu', self::PUBLIC_RELATIONS)
                    : null),
            now()->addMinutes(self::CACHE_TTL_MINUTES),
        );
        if ($menu === null) {
            return null;
        }

        // Target visibility is evaluated on every request, including contract
        // catalog restrictions, independently of the cached menu structure.
        $menu = clone $menu;
        if ($menu->published_revision_id !== null) {
            $revision = $menu->publishedRevision;
            if ($revision === null || (int) $revision->navigation_menu_id !== $menu->id
                || (int) $revision->tenant_id !== (int) $menu->tenant_id) {
                return null;
            }
            $this->loadPublishedSnapshot($menu, $revision->payload);
        }

        return $this->resolveItemTargets($menu);
    }

    public function resolveItemTargets(NavigationMenu $menu): NavigationMenu
    {
        $items = $menu->items;
        $items->loadMissing('translations');
        $slugsByType = $this->resolveEntitySlugs($items, (int) $menu->tenant_id);
        $legacyPages = $this->legacyPageLinks($items, (int) $menu->tenant_id);

        foreach ($items as $item) {
            $type = $item->linkType();
            $target = match ($type) {
                NavigationMenuItemLinkType::EXTERNAL => isset(self::LEGACY_PAGE_LINKS[$item->url])
                    ? ($legacyPages[self::LEGACY_PAGE_LINKS[$item->url]] ?? null) : $this->content->url($item->url),
                NavigationMenuItemLinkType::NONE => null,
                default => $slugsByType[$type->value][(int) $item->entity_id] ?? null,
            };
            $item->setAttribute('resolved_target', $target);
            $href = $target === null ? null : match ($type) {
                NavigationMenuItemLinkType::CMS_PAGE => CmsPageSlug::path($target, app()->getLocale()),
                NavigationMenuItemLinkType::CATEGORY => '/shop?categoryId='.$item->entity_id,
                NavigationMenuItemLinkType::PRODUCT => '/product/'.rawurlencode($target),
                default => $target,
            };
            $item->setAttribute('resolved_href', $href);
        }

        return $menu;
    }

    private function legacyPageLinks(iterable $items, int $tenantId): array
    {
        $slugs = [];
        foreach ($items as $item) {
            if ($item->linkType() === NavigationMenuItemLinkType::EXTERNAL && isset(self::LEGACY_PAGE_LINKS[$item->url])) {
                $slugs[] = self::LEGACY_PAGE_LINKS[$item->url];
            }
        }
        if ($slugs === []) {
            return [];
        }

        return CmsPage::query()->where('tenant_id', $tenantId)->published()->whereNull('moderation_held_at')
            ->whereIn('slug', array_unique($slugs))->with('translations')->get()
            ->mapWithKeys(fn (CmsPage $page) => [
                $page->slug => CmsPageSlug::path($page->translate(app()->getLocale(), false)?->slug ?? $page->slug, app()->getLocale()),
            ])->all();
    }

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
                    ->where('tenant_id', $tenantId)->published()->whereNull('moderation_held_at')
                    ->whereKey($ids)->with('translations')->get()
                    ->mapWithKeys(fn (CmsPage $page) => [$page->id => $page->translate(app()->getLocale(), false)?->slug ?? $page->slug])
                    ->all(),
                NavigationMenuItemLinkType::CATEGORY->value => Category::withoutActiveScope()
                    ->where('tenant_id', $tenantId)->where('is_active', 1)
                    ->whereKey($ids)->with('translations')->get()
                    ->mapWithKeys(fn (Category $category) => [$category->id => $category->slug ?? (string) $category->id])
                    ->all(),
                NavigationMenuItemLinkType::PRODUCT->value => Product::query()
                    ->where('products.tenant_id', $tenantId)->published()->whereKey($ids)->pluck('slug', 'id')->all(),
                default => [],
            };
        }

        return $slugs;
    }

    public function clearNavigationMenuCache(int $tenantId, ?string $location = null): void
    {
        $locations = $location === null ? NavigationMenu::withoutActiveScope()
            ->where('tenant_id', $tenantId)->pluck('location') : collect([$location]);
        foreach ($locations as $key) {
            $this->deleteCache($this->publicKey($tenantId, $key));
        }
        $this->deleteCache($this->publicKey($tenantId, 'header'));
    }

    private function publishLocked(NavigationMenu $menu): void
    {
        $this->publication->assertNotHeld($menu);
        $revision = $this->navigationMenuRepository->revisionsForMenu($menu)->where('revision', $menu->revision)->first()
            ?? $this->recordRevision($menu);
        $menu->forceFill(['is_active' => 1, 'published_revision_id' => $revision->id])->save();
        $this->publication->changed($menu, 'menu.published', ['revision' => $menu->revision]);
    }

    private function unpublishLocked(NavigationMenu $menu): void
    {
        if ($menu->is_active) {
            $menu->update(['is_active' => 0]);
            $this->publication->changed($menu, 'menu.unpublished', ['revision' => $menu->revision]);
        }
    }

    private function preserveLegacyPublication(NavigationMenu $menu): void
    {
        if ($menu->is_active && $menu->published_revision_id === null) {
            $revision = $this->recordRevision($menu);
            $menu->forceFill(['published_revision_id' => $revision->id])->save();
        }
    }

    private function recordRevision(NavigationMenu $menu): NavigationMenuRevision
    {
        $revision = (int) $menu->revision + 1;
        $menu->forceFill(['revision' => $revision])->save();
        $menu->load([
            'translations',
            'items' => fn ($query) => $query->withoutGlobalScope(ActiveScope::class)->with('translations'),
        ]);
        $items = $menu->items->map(fn (NavigationMenuItem $item): array => $item->only([
            'id', 'parent_id', 'label', 'url', 'entity_type', 'entity_id', 'target', 'sort_order', 'is_active',
        ]) + [
            'translations' => $item->translations->mapWithKeys(fn ($value): array => [
                $value->locale => ['label' => $value->label],
            ])->all(),
        ])->all();

        return NavigationMenuRevision::create([
            'tenant_id' => $menu->tenant_id,
            'navigation_menu_id' => $menu->id,
            'revision' => $revision,
            'payload' => ['translations' => $menu->getTranslationsArray(), 'items' => $items],
        ]);
    }

    private function loadPublishedSnapshot(NavigationMenu $menu, array $snapshot): void
    {
        $menu->setRelation('translations', (new NavigationMenuTranslation)->newCollection(
            collect($snapshot['translations'])->map(fn ($attributes, $locale) => new NavigationMenuTranslation(
                ['locale' => $locale] + $attributes,
            ))->values()->all(),
        ));
        $items = [];
        foreach ($snapshot['items'] as $item) {
            if ((int) $item['is_active'] !== 1) {
                continue;
            }
            $translations = $item['translations'];
            unset($item['translations']);
            $record = (new NavigationMenuItem)->newFromBuilder($item, $menu->getConnectionName());
            $record->setRelation('translations', (new NavigationMenuItemTranslation)->newCollection(
                collect($translations)->map(fn ($attributes, $locale) => new NavigationMenuItemTranslation(
                    ['locale' => $locale] + $attributes,
                ))->values()->all(),
            ));
            $items[] = $record;
        }
        $menu->setRelation('items', (new NavigationMenuItem)->newCollection($items));
    }

    private function assertRevision(NavigationMenu $menu, int $expected): void
    {
        if ((int) $menu->revision !== $expected) {
            throw new ConflictHttpException(__('cms::app.publication.revision-conflict'));
        }
    }

    private function pullItems(array &$data): ?array
    {
        $items = $data['items'] ?? null;
        unset($data['items']);

        return $items;
    }

    private function publicKey(int $tenantId, string $location): string
    {
        return CacheKeysType::cmsNavigationMenuCacheKey($tenantId, $location)
            .'-cms-'.$this->publication->generation($tenantId);
    }
}
