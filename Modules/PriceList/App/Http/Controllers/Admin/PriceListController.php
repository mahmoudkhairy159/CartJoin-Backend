<?php

declare(strict_types=1);

namespace Modules\PriceList\App\Http\Controllers\Admin;

use Exception;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Modules\BaseModule\App\Http\Controllers\BaseController;
use Modules\PriceList\App\Contracts\PriceListServiceInterface;
use Modules\PriceList\App\Models\PriceList;
use Modules\PriceList\App\resources\Tenant\PriceList\PriceListCollection;
use Modules\PriceList\App\resources\Tenant\PriceList\PriceListResource;

/**
 * Admin (platform) surface for price lists — read-only cross-tenant oversight.
 * The Tenant surface (Modules\PriceList\App\Http\Controllers\Tenant) owns all
 * create/update/delete; the platform admin only inspects.
 */
class PriceListController extends BaseController
{
    public function __construct(
        protected PriceListServiceInterface $priceListService
    ) {
        Auth::setDefaultDriver('admin-api');

        $this->middleware('auth:admin-api');
        $this->middleware('permission:price_lists.show')->only(['index', 'show']);
    }

    protected function getService(): PriceListServiceInterface
    {
        return $this->priceListService;
    }

    protected function resourceClass(): string
    {
        return PriceListResource::class;
    }

    protected function collectionClass(): string
    {
        return PriceListCollection::class;
    }

    protected function indexFilters(Request $request): array
    {
        return $request->only(['search', 'tenantId', 'userGroupId', 'currencyId', 'isActive', 'dateRange']);
    }

    protected function indexWith(): array
    {
        // `userGroup` feeds the readable user-group name on list rows
        // (display-only, whenLoaded on the shared resource); `name` is a
        // plain column on user_groups, so the whole-relation load is safe.
        return ['tenant', 'currency', 'userGroup'];
    }

    protected function indexWithCount(): array
    {
        return ['items'];
    }

    protected function showWith(): array
    {
        return ['tenant', 'currency', 'items'];
    }

    public function index(Request $request): JsonResponse
    {
        return $this->handleIndex($request);
    }

    /**
     * Enriched show: the priced lines carry a readable variant label instead
     * of a bare `variant_id`.
     */
    public function show(int $id): JsonResponse
    {
        try {
            $priceList = $this->priceListService->findOneById(
                $id,
                $this->showWith(),
                $this->showSelected(),
                $this->showWithCount(),
            );

            if ($priceList instanceof PriceList) {
                $this->attachVariantLabels($priceList);
            }

            return $this->successResponse(new PriceListResource($priceList));
        } catch (Exception $e) {
            return $this->handleNotFoundException($e);
        }
    }

    /**
     * Attach display-only `variant_name`/`variant_sku` attributes to the
     * detail's item lines.
     *
     * FK-level lookup through the query builder — the module deliberately
     * keeps no PHP import of the Product module (documentation/dependency-map.md),
     * so the labels come from two bounded queries over `product_variants` and
     * its translations table, preferring the request locale with the
     * translatable fallback locale behind it.
     */
    private function attachVariantLabels(PriceList $priceList): void
    {
        $items = $priceList->items;
        if ($items === null || $items->isEmpty()) {
            return;
        }

        $variantIds = $items->pluck('variant_id')->unique()->all();
        $locales = array_values(array_unique(array_filter([
            app()->getLocale(),
            config('translatable.fallback_locale', config('app.fallback_locale')),
        ])));

        $skus = DB::table('product_variants')
            ->whereIn('id', $variantIds)
            ->pluck('sku', 'id');

        $namesByVariant = [];
        foreach (
            DB::table('product_variant_translations')
                ->whereIn('variant_id', $variantIds)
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
            $item->setAttribute('variant_sku', $skus[$item->variant_id] ?? null);
        }
    }
}
