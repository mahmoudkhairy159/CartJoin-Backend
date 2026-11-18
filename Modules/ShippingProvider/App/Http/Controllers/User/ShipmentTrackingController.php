<?php

declare(strict_types=1);

namespace Modules\ShippingProvider\App\Http\Controllers\User;

use App\Contracts\Tenancy\TenantContextInterface;
use App\Exceptions\Tenancy\TenantContextMissing;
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
     * Resolve the current storefront independently of signup origin and look
     * up the shipment. Wrong-tenant IDs return 404 — Principle I.
     */
    public function track(int $id): JsonResponse
    {
        $tenantId = $this->resolveUserTenantId();

        $result = $this->trackingService->track($tenantId, $id, (int) auth('user-api')->id());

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

    /** The signup-origin tenant never scopes private tracking. */
    protected function resolveUserTenantId(): int
    {
        $tenantId = app(TenantContextInterface::class)->id();
        if ($tenantId === null) {
            throw new TenantContextMissing(static::class);
        }

        return $tenantId;
    }
}
