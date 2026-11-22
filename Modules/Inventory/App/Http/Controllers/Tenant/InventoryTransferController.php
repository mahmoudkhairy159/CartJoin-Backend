<?php

declare(strict_types=1);

namespace Modules\Inventory\App\Http\Controllers\Tenant;

use App\Contracts\Tenancy\TenantContextInterface;
use App\Traits\ApiResponseTrait;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\JsonResponse;
use Modules\Inventory\App\Contracts\InventoryTransferServiceInterface;
use Modules\Inventory\App\Exceptions\InsufficientStockException;
use Modules\Inventory\App\Http\Requests\Tenant\StoreInventoryTransferRequest;

final readonly class InventoryTransferController
{
    use ApiResponseTrait;

    public function __construct(private TenantContextInterface $context, private InventoryTransferServiceInterface $transfers) {}

    public function store(StoreInventoryTransferRequest $request): JsonResponse
    {
        try {
            $transfer = $this->transfers->move((int) $this->context->id(), $request->validated(), $request->user('tenant-api'));

            return $this->successResponse($transfer->only(['id', 'variant_id', 'from_location_id', 'to_location_id', 'quantity']));
        } catch (ModelNotFoundException) {
            return $this->errorResponse([], __('basemodule::app.not-found'), 404);
        } catch (InsufficientStockException) {
            return $this->errorResponse([], __('inventory::transfer.insufficient_stock'), 409);
        }
    }
}
