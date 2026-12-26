<?php

declare(strict_types=1);

namespace Modules\PriceList\App\Http\Controllers\Tenant;

use App\Contracts\Tenancy\TenantContextInterface;
use Exception;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Modules\BaseModule\App\Http\Controllers\BaseController;
use Modules\BaseModule\App\Http\Requests\Tenant\TenantResourceIndexRequest;
use Modules\PriceList\App\Contracts\PriceListServiceInterface;
use Modules\PriceList\App\Exceptions\PriceListRevisionConflict;
use Modules\PriceList\App\Http\Requests\Tenant\PriceList\IndexPriceListItemsRequest;
use Modules\PriceList\App\Http\Requests\Tenant\PriceList\PriceListRevisionRequest;
use Modules\PriceList\App\Http\Requests\Tenant\PriceList\ShowPriceListRequest;
use Modules\PriceList\App\Http\Requests\Tenant\PriceList\StorePriceListRequest;
use Modules\PriceList\App\Http\Requests\Tenant\PriceList\SyncItemsRequest;
use Modules\PriceList\App\Http\Requests\Tenant\PriceList\UpdatePriceListRequest;
use Modules\PriceList\App\resources\Tenant\PriceList\PriceListCollection;
use Modules\PriceList\App\resources\Tenant\PriceList\PriceListResource;
use Modules\PriceList\App\resources\Tenant\PriceListItem\PriceListItemCollection;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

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

    public const INDEX_FILTERS = ['search', 'userGroupId', 'currencyId', 'isActive', 'dateRange'];

    protected function indexFilters(Request $request): array
    {
        return array_merge(
            parent::indexFilters($request),
            ['tenantId' => $this->resolvedTenantId()],
        );
    }

    protected function indexWith(): array
    {
        return [
            'currency', 'userGroup:id,tenant_id,name,archived_at', 'tenantSettings:id,tenant_id,timezone',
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

    protected function resolvedTenantId(): ?int
    {
        return app(TenantContextInterface::class)->id();
    }

    public function index(TenantResourceIndexRequest $request): JsonResponse
    {
        return $this->handleIndex($request);
    }

    public function store(StorePriceListRequest $request): JsonResponse
    {
        try {
            $list = $this->priceListService->createOne($request->validated());

            return $this->successResponse([
                'id' => $list->id,
                'revision' => $list->revision,
            ], $this->createdMessage(), 201);
        } catch (Exception $e) {
            return $this->mutationFailure($e);
        }
    }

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

    public function update(UpdatePriceListRequest $request, int $id): JsonResponse
    {
        try {
            $revision = $this->priceListService->updateHeader($id, $request->validated(), $request->expectedRevision());

            return $this->successResponse(['revision' => $revision], $this->updatedMessage());
        } catch (Exception $e) {
            return $this->mutationFailure($e);
        }
    }

    public function destroy(PriceListRevisionRequest $request, int $id): JsonResponse
    {
        try {
            $this->priceListService->deleteOne($id, $request->expectedRevision());

            return $this->messageResponse($this->deletedMessage());
        } catch (Exception $e) {
            return $this->mutationFailure($e);
        }
    }

    public function items(IndexPriceListItemsRequest $request, int $id): JsonResponse
    {
        try {
            $page = $this->priceListService->getItems($id, $request->perPage());
            $items = new PriceListItemCollection($page->items);

            return $this->successResponse($request->includeRevision()
                ? ['revision' => $page->revision, 'page' => $items]
                : $items);
        } catch (Exception $e) {
            return $this->handleNotFoundException($e);
        }
    }

    public function syncItems(SyncItemsRequest $request, int $id): JsonResponse
    {
        try {
            $revision = $this->priceListService->syncItems($id, $request->validated('items'), $request->expectedRevision());

            return $this->successResponse(['revision' => $revision], __('pricelist::app.price-lists.items-synced'));
        } catch (Exception $e) {
            return $this->mutationFailure($e);
        }
    }

    public function deleteItem(PriceListRevisionRequest $request, int $id, int $item): JsonResponse
    {
        try {
            $revision = $this->priceListService->deleteItem($id, $item, $request->expectedRevision());

            return $this->successResponse(['revision' => $revision], __('pricelist::app.price-lists.item-deleted'));
        } catch (Exception $e) {
            return $this->mutationFailure($e);
        }
    }

    private function mutationFailure(Exception $exception): JsonResponse
    {
        if ($exception instanceof ConflictHttpException) {
            return $this->errorResponse([], $exception->getMessage(), 409);
        }
        if ($exception instanceof PriceListRevisionConflict) {
            return response()->json([
                'data' => ['current_revision' => $exception->currentRevision],
                'message' => $exception->getMessage(),
                'success' => false,
                'statusCode' => 409,
            ], 409);
        }

        if ($exception instanceof ValidationException) {
            return $this->errorResponse($exception->errors(), __('basemodule::app.validation-error-message'), 422);
        }

        return $this->handleNotFoundException($exception);
    }
}
