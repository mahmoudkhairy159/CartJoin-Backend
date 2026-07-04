<?php

declare(strict_types=1);

namespace Modules\Inventory\App\Http\Controllers\Tenant;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Modules\BaseModule\App\Http\Controllers\BaseController;
use Modules\Inventory\App\Contracts\InventoryLocationServiceInterface;
use Modules\Inventory\App\Http\Requests\Tenant\InventoryLocation\StoreInventoryLocationRequest;
use Modules\Inventory\App\Http\Requests\Tenant\InventoryLocation\UpdateInventoryLocationRequest;
use Modules\Inventory\App\resources\Tenant\InventoryLocation\InventoryLocationCollection;
use Modules\Inventory\App\resources\Tenant\InventoryLocation\InventoryLocationResource;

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

    protected function indexFilters(Request $request): array
    {
        $tenantId = Auth::guard('tenant-api')->user()->tenant_id;

        return array_merge(
            $request->only(['search', 'type', 'isActive']),
            ['tenantId' => $tenantId]
        );
    }

    protected function storeData(Request $request): array
    {
        $tenantId = Auth::guard('tenant-api')->user()->tenant_id;

        return array_merge($request->validated(), ['tenant_id' => $tenantId]);
    }

    public function store(StoreInventoryLocationRequest $request)
    {
        $location = $this->getService()->createOne($this->storeData($request));

        return $this->successResponse(
            new ($this->resourceClass())($location),
            201
        );
    }

    public function update(UpdateInventoryLocationRequest $request, int $id)
    {
        $location = $this->getService()->updateOneById($id, $request->validated());

        return $this->successResponse(new ($this->resourceClass())($location));
    }
}
