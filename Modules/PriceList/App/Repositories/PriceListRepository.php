<?php

declare(strict_types=1);

namespace Modules\PriceList\App\Repositories;

use App\Support\ApiPagination;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Modules\BaseModule\App\Repositories\CustomBaseRepository;
use Modules\PriceList\App\DTOs\PriceListItemPage;
use Modules\PriceList\App\Models\PriceList;
use Modules\PriceList\App\Models\PriceListVersion;

class PriceListRepository extends CustomBaseRepository
{
    public function model(): string
    {
        return PriceList::class;
    }

    protected function fileFields(): array
    {
        return [];
    }

    public function lockForWrite(int $id): PriceList
    {
        return $this->applyTenantPredicate(PriceList::withoutActiveScope())->lockForUpdate()->findOrFail($id);
    }

    public function findScoped(int $id): PriceList
    {
        return $this->applyTenantPredicate($this->model->newQuery())->findOrFail($id);
    }

    public function isReadable(int $id, bool $requiresDraft): bool
    {
        $query = $this->applyTenantPredicate($this->model->newQuery())->whereKey($id);
        if ($requiresDraft) {
            $query->whereHas('versions', static fn (Builder $versions) => $versions
                ->whereColumn('price_list_versions.tenant_id', 'price_lists.tenant_id')
                ->whereNull('published_at'));
        }

        return $query->exists();
    }

    public function legacyLists(int $tenantId): Builder
    {
        return PriceList::withoutActiveScope()->where('price_lists.tenant_id', $tenantId)->doesntHave('versions');
    }

    protected function applySorting(Builder $query, ?string $sortBy, string $sortDirection): void
    {
        if (! in_array($sortBy, ['name', 'is_active'], true)) {
            parent::applySorting($query, $sortBy, $sortDirection);

            return;
        }

        $direction = strtolower($sortDirection) === 'asc' ? 'asc' : 'desc';
        $effectiveValue = DB::table('price_list_versions')->select($sortBy)
            ->whereColumn('price_list_id', 'price_lists.id')->whereColumn('tenant_id', 'price_lists.tenant_id')
            ->whereNotNull('published_at')->whereNull('cancelled_at')->where('activates_at', '<=', PriceListVersion::utcTimestamp(now()))
            ->orderByDesc('activates_at')->orderByDesc('id')->limit(1);

        $query->orderByRaw("COALESCE(({$effectiveValue->toSql()}), price_lists.{$sortBy}) {$direction}", $effectiveValue->getBindings())
            ->orderBy('price_lists.id', $direction);
    }

    public function itemPage(int $id, int $perPage): PriceListItemPage
    {
        return DB::transaction(function () use ($id, $perPage): PriceListItemPage {
            $list = $this->applyTenantPredicate($this->model->newQuery())
                ->sharedLock()->findOrFail($id);
            $version = $list->effectiveVersion()->first();
            $query = $version === null
                ? $list->items()->select('id', 'price_list_id', 'variant_id', 'price', 'min_quantity')
                : $this->versionItemsForLegacyRead($version);
            $items = $query->orderBy('id')->paginate(ApiPagination::limit($perPage));
            $this->attachVariantLabels($items->getCollection(), (int) $list->tenant_id);

            return new PriceListItemPage($items, (int) $list->revision);
        });
    }

    public function versionItemsForLegacyRead(PriceListVersion $version): HasMany
    {
        return $version->items()->select('id', 'variant_id', 'price', 'min_quantity')
            ->selectRaw('? as price_list_id', [$version->price_list_id]);
    }

    /** @return Collection<int, object> */
    public function variantOwners(int $tenantId, array $variantIds): Collection
    {
        return DB::table('product_variants as variants')
            ->join('products', 'products.id', '=', 'variants.product_id')
            ->where('variants.tenant_id', $tenantId)
            ->where('products.tenant_id', $tenantId)
            ->whereIntegerInRaw('variants.id', $variantIds)
            ->get(['variants.id', 'products.vendor_id'])
            ->keyBy('id');
    }

    public function upsertItems(array $items): void
    {
        DB::table('price_list_items')->upsert(
            $items,
            ['price_list_id', 'variant_id'],
            ['price', 'min_quantity', 'updated_at'],
        );
    }

    /**
     * Attach variant labels and parent product IDs to the item lines.
     *
     * FK-level lookup through the query builder — the module deliberately
     * keeps no PHP import of the Product module (documentation/dependency-map.md),
     * so the labels come from two bounded queries over `product_variants` and
     * its translations table, preferring the request locale with the
     * translatable fallback locale behind it.
     */
    public function attachVariantLabels(iterable $items, int $tenantId): void
    {
        $items = collect($items);
        if ($items->isEmpty()) {
            return;
        }

        $variantIds = $items->pluck('variant_id')->unique()->all();
        $locales = array_values(array_unique(array_filter([
            app()->getLocale(),
            config('translatable.fallback_locale', config('app.fallback_locale')),
        ])));

        $variants = DB::table('product_variants')
            ->where('tenant_id', $tenantId)
            ->whereIn('id', $variantIds)
            ->get(['id', 'sku', 'product_id'])
            ->keyBy('id');

        $products = DB::table('products')
            ->where('tenant_id', $tenantId)
            ->whereIn('id', $variants->pluck('product_id')->unique()->all())
            ->pluck('id');

        $namesByProduct = [];
        foreach (
            DB::table('product_translations')
                ->whereIn('product_id', $products)
                ->whereIn('locale', $locales)
                ->orderByRaw('CASE WHEN locale = ? THEN 0 ELSE 1 END', [$locales[0]])
                ->get(['product_id', 'name']) as $translation
        ) {
            $namesByProduct[$translation->product_id] ??= $translation->name;
        }

        $namesByVariant = [];
        foreach (
            DB::table('product_variant_translations')
                ->whereIn('variant_id', $variants->keys())
                ->whereIn('locale', $locales)
                ->orderByRaw('CASE WHEN locale = ? THEN 0 ELSE 1 END', [$locales[0]])
                ->get(['variant_id', 'locale', 'name']) as $translation
        ) {
            // First writer wins: the query already ordered the request locale
            // ahead of the fallback locale.
            $namesByVariant[$translation->variant_id] ??= $translation->name;
        }

        foreach ($items as $item) {
            $item->setAttribute('variant_name', $namesByVariant[$item->variant_id] ?? null);
            $variant = $variants->get($item->variant_id);
            $item->setAttribute('variant_sku', $variant?->sku);
            $item->setAttribute('product_id', $variant?->product_id);
            $item->setAttribute('product_name', $namesByProduct[$variant?->product_id] ?? null);
        }
    }
}
