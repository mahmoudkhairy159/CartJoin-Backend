<?php

declare(strict_types=1);

namespace Modules\PriceList\App\Http\Controllers\Admin;

use Exception;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Auth;
use Modules\BaseModule\App\Http\Controllers\BaseController;
use Modules\BaseModule\App\Http\Requests\Admin\AdminResourceIndexRequest;
use Modules\PriceList\App\Contracts\PriceListServiceInterface;
use Modules\PriceList\App\Http\Requests\Admin\PriceList\IndexPriceListItemsRequest;
use Modules\PriceList\App\Http\Requests\Admin\PriceList\ShowPriceListRequest;
use Modules\PriceList\App\resources\Tenant\PriceList\PriceListCollection;
use Modules\PriceList\App\resources\Tenant\PriceList\PriceListResource;
use Modules\PriceList\App\resources\Tenant\PriceListItem\PriceListItemCollection;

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
        $this->middleware('permission:price_lists.show')->only(['index', 'show', 'items']);
        $this->middleware('permission:tenants.cross-tenant')->only(['index', 'show', 'items']);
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

    public const INDEX_FILTERS = ['search', 'tenantId', 'userGroupId', 'currencyId', 'isActive', 'dateRange'];

    protected function indexWith(): array
    {
        return [
            'tenant.translations', 'currency', 'userGroup:id,tenant_id,name,archived_at', 'tenantSettings:id,tenant_id,timezone',
            'effectiveVersion' => fn ($query) => $query->with(['currency:id,code', 'userGroup:id,tenant_id,name,archived_at', 'tenantSettings:id,tenant_id,timezone'])->withCount('items'),
        ];
    }

    protected function indexWithCount(): array
    {
        return ['items', 'versions'];
    }

    protected function showWith(): array
    {
        return [...$this->indexWith(), 'items'];
    }

    protected function showWithCount(): array
    {
        return ['items', 'versions'];
    }

    public function index(AdminResourceIndexRequest $request): JsonResponse
    {
        return $this->handleIndex($request);
    }

    /**
     * Enriched show: the priced lines carry a readable variant label instead
     * of a bare `variant_id`.
     */
    public function show(ShowPriceListRequest $request, int $id): JsonResponse
    {
        try {
            $relations = $this->showWith();
            if (! $request->includeItems()) {
                $relations = array_filter($relations, static fn ($relation): bool => $relation !== 'items');
            }

            $priceList = $this->priceListService->findWithVariantLabels(
                $id,
                $relations,
                $this->showSelected(),
                $this->showWithCount(),
            );

            return $this->successResponse(new PriceListResource($priceList));
        } catch (Exception $e) {
            return $this->handleNotFoundException($e);
        }
    }

    public function items(IndexPriceListItemsRequest $request, int $id): JsonResponse
    {
        try {
            $page = $this->priceListService->getItems($id, $request->perPage());

            return $this->successResponse(new PriceListItemCollection($page->items));
        } catch (Exception $e) {
            return $this->handleNotFoundException($e);
        }
    }
}
