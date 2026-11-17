<?php

declare(strict_types=1);

namespace Modules\ShippingProvider\App\Http\Controllers\User;

use App\Contracts\Tenancy\TenantContextInterface;
use App\Http\Controllers\Controller;
use App\Traits\ApiResponseTrait;
use Illuminate\Http\JsonResponse;
use Modules\ShippingProvider\App\Contracts\ShipmentTrackingServiceInterface;
use Modules\ShippingProvider\App\resources\User\ShipmentTracking\ShipmentTrackingResource;

class ShipmentTrackingController extends Controller
{
    use ApiResponseTrait;

    public function __construct(
        private readonly ShipmentTrackingServiceInterface $trackingService,
    ) {
        $this->middleware('auth:user-api');
    }

    /**
     * Resolve the tenant_id from the authenticated user's session and look
     * up the shipment. Wrong-tenant IDs return 404 — Principle I.
     */
    public function track(int $id): JsonResponse
    {
        $tenantId = $this->resolveUserTenantId();

        $result = $this->trackingService->track($tenantId, $id);

        if (! $result) {
            return $this->errorResponse(
                [],
                __('shippingprovider::app.tracking.not-found'),
                404,
            );
        }

        return $this->successResponse(
            new ShipmentTrackingResource($result),
            '',
        );
    }

    /**
     * Users belong to a tenant via their session/header context. For MVP we
     * rely on the resolved tenant header (X-Tenant-Id) — same source the
     * Cart module uses. Fall back to the user's stored tenant_id when
     * available.
     */
    protected function resolveUserTenantId(): int
    {
        $fromHeader = request()->header('X-Tenant-Id');

        if ($fromHeader) {
            return (int) $fromHeader;
        }

        $user = auth('user-api')->user();

        return (int) app(TenantContextInterface::class)->id();
    }
}
