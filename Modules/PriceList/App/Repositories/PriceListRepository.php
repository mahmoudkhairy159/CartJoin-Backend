<?php

declare(strict_types=1);

namespace Modules\PriceList\App\Repositories;

use Illuminate\Support\Facades\DB;
use Modules\BaseModule\App\Repositories\CustomBaseRepository;
use Modules\PriceList\App\Models\PriceList;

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
        }
    }
}
