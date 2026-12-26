<?php

declare(strict_types=1);

namespace Modules\Inventory\App\Http\Controllers\Tenant;

use App\Contracts\Tenancy\TenantContextInterface;
use App\Exceptions\Tenancy\TenantContextMissing;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Modules\BaseModule\App\Http\Controllers\BaseController;
use Modules\BaseModule\App\Http\Requests\Tenant\TenantResourceIndexRequest;
use Modules\Inventory\App\Contracts\InventoryLocationServiceInterface;
use Modules\Inventory\App\Exceptions\InventoryLocationRetained;
use Modules\Inventory\App\Http\Requests\Tenant\InventoryLocation\StoreInventoryLocationRequest;
use Modules\Inventory\App\Http\Requests\Tenant\InventoryLocation\UpdateInventoryLocationRequest;
use Modules\Inventory\App\resources\Tenant\InventoryLocation\InventoryLocationCollection;
use Modules\Inventory\App\resources\Tenant\InventoryLocation\InventoryLocationResource;
use Modules\Tenant\App\Contracts\BranchStaffAccessInterface;

class InventoryLocationController extends BaseController
{
    public function __construct(
        protected InventoryLocationServiceInterface $inventoryLocationService,
    ) {
        $this->middleware('auth:tenant-api');
        $this->middleware('tenantPermission:inventory.locations.show')->only(['index', 'show']);
        $this->middleware('tenantPermission:inventory.locations.create')->only(['store']);
        $this->middleware('tenantPermission:inventory.locations.update')->only(['update']);
        $this->middleware('tenantPermission:inventory.locations.destroy')->only(['destroy']);
    }

    protected function getService(): InventoryLocationServiceInterface
    {
        return $this->inventoryLocationService;
    }

    protected function resourceClass(): string
    {
        return InventoryLocationResource::class;
    }

    protected function collectionClass(): string
    {
        return InventoryLocationCollection::class;
    }

    /**
     * @return list<string>
     */
    protected function indexSortableColumns(): array
    {
        return [
            ...parent::indexSortableColumns(),
            'code',
            'type',
            'is_active',
        ];
    }

    protected function indexWith(): array
    {
        return ['translations', 'branch.translations'];
    }

    protected function showWith(): array
    {
        return $this->indexWith();
    }

    public const INDEX_FILTERS = ['search', 'type', 'isActive'];

    protected function indexFilters(Request $request): array
    {
        $tenantId = $this->resolvedTenantId();
        $branches = app(BranchStaffAccessInterface::class)->currentBranchIds($tenantId);

        return array_merge(
            parent::indexFilters($request),
            ['tenantId' => $tenantId],
            $branches === null ? [] : ['staffBranchIds' => $branches === [] ? [0] : $branches],
        );
    }

    protected function storeData(Request $request): array
    {
        $tenantId = app(TenantContextInterface::class)->id();

        return array_merge($request->validated(), ['tenant_id' => $tenantId]);
    }

    /**
     * Resolve the authenticated tenant's ID from the active guard.
     * Called within action methods — after auth middleware has run.
     */
    protected function resolvedTenantId(): int
    {
        $tenantId = app(TenantContextInterface::class)->id();

        if ($tenantId === null) {
            throw new TenantContextMissing(static::class);
        }

        return $tenantId;
    }

    /**
     * Verify the location belongs to the authenticated tenant (Principle I).
     * Throws a "not found" message so a cross-tenant miss maps to 404,
     * never 403 (anti-enumeration).
     */
    protected function requireTenantOwnership(int $id): void
    {
        $location = $this->inventoryLocationService->findOneById($id);
        $tenantId = $this->resolvedTenantId();
        $branches = app(BranchStaffAccessInterface::class)->currentBranchIds($tenantId);

        if ((int) $location->tenant_id !== $tenantId
            || ($branches !== null && ! in_array((int) $location->tenant_branch_id, $branches, true))) {
            throw new \Exception(__('basemodule::app.not-found'));
        }
    }

    public function index(TenantResourceIndexRequest $request): JsonResponse
    {
        return $this->handleIndex($request);
    }

    public function show(int $id): JsonResponse
    {
        try {
            $this->requireTenantOwnership($id);

            return $this->handleShow($id);
        } catch (\Exception $e) {
            return $this->handleNotFoundException($e);
        }
    }

    public function store(StoreInventoryLocationRequest $request): JsonResponse
    {
        $location = $this->getService()->createOne($this->storeData($request));

        return $this->successResponse(
            new ($this->resourceClass())($location),
            $this->createdMessage()
        );
    }

    public function update(UpdateInventoryLocationRequest $request, int $id): JsonResponse
    {
        try {
            $this->requireTenantOwnership($id);

            $this->getService()->updateOne($request->validated(), $id);

            return $this->handleShow($id);
        } catch (\Exception $e) {
            return $this->handleNotFoundException($e);
        }
    }

    public function destroy(int $id): JsonResponse
    {
        try {
            $this->requireTenantOwnership($id);

            $deleted = $this->inventoryLocationService->deleteOne($id);

            return $this->messageResponse($deleted ? $this->deletedMessage() : __('basemodule::app.delete-failed'), $deleted, $deleted ? 200 : 409);
        } catch (InventoryLocationRetained $exception) {
            return $this->errorResponse([], $exception->getMessage(), 409);
        } catch (\Exception $e) {
            return $this->handleNotFoundException($e);
        }
    }
}
