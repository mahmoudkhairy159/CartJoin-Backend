<?php

declare(strict_types=1);

namespace Modules\PriceList\App\Http\Controllers\Tenant;

use App\Contracts\Tenancy\TenantContextInterface;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Modules\BaseModule\App\Http\Controllers\BaseController;
use Modules\PriceList\App\Contracts\PriceListServiceInterface;
use Modules\PriceList\App\Http\Requests\Tenant\PriceList\StorePriceListRequest;
use Modules\PriceList\App\Http\Requests\Tenant\PriceList\SyncItemsRequest;
use Modules\PriceList\App\Http\Requests\Tenant\PriceList\UpdatePriceListRequest;
use Modules\PriceList\App\Models\PriceList;
use Modules\PriceList\App\resources\Tenant\PriceList\PriceListCollection;
use Modules\PriceList\App\resources\Tenant\PriceList\PriceListResource;
use Modules\PriceList\App\resources\Tenant\PriceListItem\PriceListItemCollection;

class PriceListController extends BaseController
{
    public function __construct(
        protected PriceListServiceInterface $priceListService
    ) {
        Auth::setDefaultDriver('tenant-api');

        $this->middleware('auth:tenant-api');
        $this->middleware('tenantPermission:price_lists.show')->only(['index', 'show', 'items']);
        $this->middleware('tenantPermission:price_lists.create')->only(['store']);
        $this->middleware('tenantPermission:price_lists.update')->only(['update']);
        $this->middleware('tenantPermission:price_lists.destroy')->only(['destroy']);
        $this->middleware('tenantPermission:price_lists.manage_items')->only(['syncItems', 'deleteItem']);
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

    /**
     * @return list<string>
     */
    protected function indexSortableColumns(): array
    {
        return [
            ...parent::indexSortableColumns(),
            'name',
            'is_active',
        ];
    }

    protected function indexFilters(Request $request): array
    {
        return array_merge(
            $request->only(['search', 'userGroupId', 'currencyId', 'isActive', 'dateRange']),
            ['tenantId' => $this->resolvedTenantId()],
        );
    }

    protected function indexWith(): array
    {
        return ['currency', 'userGroup'];
    }

    protected function indexWithCount(): array
    {
        return ['items'];
    }

    protected function showWith(): array
    {
        return ['currency', 'userGroup', 'items'];
    }

    protected function createdMessage(): string
    {
        return __('pricelist::app.price-lists.created-successfully');
    }

    protected function updatedMessage(): string
    {
        return __('pricelist::app.price-lists.updated-successfully');
    }

    protected function deletedMessage(): string
    {
        return __('pricelist::app.price-lists.deleted-successfully');
    }

    /**
     * Resolve the list, enforcing tenant ownership (cross-tenant → 404,
     * never 403 — anti-enumeration, constitution Principle I).
     */
    protected function requireTenantOwnership(int $id): PriceList
    {
        $list = $this->priceListService->findOneById($id);

        if ((int) $list->tenant_id !== (int) $this->resolvedTenantId()) {
            throw new \Exception(__('basemodule::app.not-found'));
        }

        return $list;
    }

    protected function resolvedTenantId(): ?int
    {
        return app(TenantContextInterface::class)->id();
    }

    public function index(Request $request): JsonResponse
    {
        return $this->handleIndex($request);
    }

    public function store(StorePriceListRequest $request): JsonResponse
    {
        try {
            $this->priceListService->createOne($request->validated());

            return $this->messageResponse($this->createdMessage(), true, 201);
        } catch (\Exception $e) {
            return $this->internalServerErrorResponse($e);
        }
    }

    public function show(int $id): JsonResponse
    {
        try {
            $this->requireTenantOwnership($id);

            $priceList = $this->priceListService->findWithVariantLabels(
                $id,
                $this->showWith(),
                $this->showSelected(),
                $this->showWithCount(),
            );

            return $this->successResponse(new PriceListResource($priceList));
        } catch (\Exception $e) {
            return $this->handleNotFoundException($e);
        }
    }

    public function update(UpdatePriceListRequest $request, int $id): JsonResponse
    {
        try {
            $this->requireTenantOwnership($id);

            return $this->handleUpdate($request, $id);
        } catch (\Exception $e) {
            return $this->handleNotFoundException($e);
        }
    }

    public function destroy(int $id): JsonResponse
    {
        try {
            $this->requireTenantOwnership($id);

            return $this->handleDestroy($id);
        } catch (\Exception $e) {
            return $this->handleNotFoundException($e);
        }
    }

    public function items(int $id): JsonResponse
    {
        try {
            $this->requireTenantOwnership($id);
            $items = $this->priceListService->getItems($id, [], (int) request()->integer('per_page', 15));

            return $this->successResponse(new PriceListItemCollection($items));
        } catch (\Exception $e) {
            return $this->handleNotFoundException($e);
        }
    }

    public function syncItems(SyncItemsRequest $request, int $id): JsonResponse
    {
        try {
            $this->requireTenantOwnership($id);
            $this->priceListService->syncItems($id, $request->validated('items'));

            return $this->messageResponse(__('pricelist::app.price-lists.items-synced'), true, 200);
        } catch (\Exception $e) {
            return $this->handleNotFoundException($e);
        }
    }

    public function deleteItem(int $id, int $item): JsonResponse
    {
        try {
            $this->requireTenantOwnership($id);
            $this->priceListService->deleteItem($id, $item);

            return $this->messageResponse(__('pricelist::app.price-lists.item-deleted'), true, 200);
        } catch (\Exception $e) {
            return $this->handleNotFoundException($e);
        }
    }
}
