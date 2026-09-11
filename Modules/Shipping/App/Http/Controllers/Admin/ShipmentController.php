<?php

declare(strict_types=1);

namespace Modules\Shipping\App\Http\Controllers\Admin;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Modules\BaseModule\App\Http\Controllers\BaseController;
use Modules\Shipping\App\Contracts\ShipmentServiceInterface;
use Modules\Shipping\App\resources\Admin\Shipment\ShipmentCollection;
use Modules\Shipping\App\resources\Admin\Shipment\ShipmentResource;

class ShipmentController extends BaseController
{
    public function __construct(
        protected ShipmentServiceInterface $shipmentService,
    ) {
        Auth::setDefaultDriver('admin-api');

        $this->middleware('auth:admin-api');
        $this->middleware('permission:shipments.show')->only(['index', 'show']);
    }

    protected function getService(): ShipmentServiceInterface
    {
        return $this->shipmentService;
    }

    protected function resourceClass(): string
    {
        return ShipmentResource::class;
    }

    protected function collectionClass(): string
    {
        return ShipmentCollection::class;
    }

    /**
     * Cross-tenant list. Base getAll() does not tenant-scope (admin is global).
     */
    public function index(Request $request): JsonResponse
    {
        return $this->handleIndex($request);
    }

    public function show(int $id): JsonResponse
    {
        return $this->handleShow($id);
    }

    protected function indexWith(): array
    {
        return ['tenant', 'shippingMethod', 'vendor', 'events'];
    }

    /**
     * Every key ShipmentFilter implements. The inherited BaseController
     * whitelist dropped orderId/vendorId/dateRange (SHIP-OPEN-4), which made
     * order- and vendor-scoped shipment tabs impossible on the admin surface.
     */
    protected function indexFilters(Request $request): array
    {
        return $request->only(['search', 'status', 'tenantId', 'orderId', 'vendorId', 'dateRange']);
    }
}
