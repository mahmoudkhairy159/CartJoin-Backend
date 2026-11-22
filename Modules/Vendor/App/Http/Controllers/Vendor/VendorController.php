<?php

declare(strict_types=1);

namespace Modules\Vendor\App\Http\Controllers\Vendor;

use App\Http\Controllers\Controller;
use App\Traits\ApiResponseTrait;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Auth;
use Modules\Vendor\App\Contracts\VendorServiceInterface;
use Modules\Vendor\App\Http\Requests\Vendor\Vendor\UpdateVendorRequest;
use Modules\Vendor\App\resources\Vendor\Vendor\VendorResource;

/**
 * Vendor portal (vendor-api guard) self-service for the acting vendor's own
 * organization profile. Only show/update of the authenticated vendor's record.
 *
 * The `Vendor` entity is global (no `tenant_id`) — there is no per-tenant
 * column to filter on here — but the route group still runs
 * `ResolveVendorTenantMiddleware`, so every profile request must carry a
 * valid `X-Tenant-ID` resolving to an `approved` `tenant_vendors` workspace
 * (Constitution Principle IV) before this controller is reached. `vendor_id`
 * is always resolved from the auth context, never the body.
 */
class VendorController extends Controller
{
    use ApiResponseTrait;

    protected string $guard;

    protected array $_config;

    protected ?int $vendorID;

    public function __construct(
        protected VendorServiceInterface $vendorService
    ) {
        $this->guard = 'vendor-api';

        Auth::setDefaultDriver($this->guard);
        $this->_config = request('_config') ?? [];
        $this->vendorID = Auth::guard('vendor-api')->user()?->vendor_id;

        $this->middleware('auth:'.$this->guard);
        $this->middleware(['vendorPermission:my-vendor.show'])->only(['show', 'workspaceCommerce']);
        $this->middleware(['vendorPermission:my-vendor.update'])->only(['update']);
    }

    public function workspaceCommerce(
        \App\Contracts\Tenancy\TenantContextInterface $context,
        \Modules\Vendor\App\Services\VendorFulfillment $fulfillment,
        \Modules\Vendor\App\Services\SellerPlacements $placements,
    ): JsonResponse {
        $tenantId = (int) $context->id();
        $linkId = $fulfillment->linkId($tenantId, (int) auth('vendor-api')->user()->vendor_id);

        return $this->successResponse(['fulfillment' => $fulfillment->settings($tenantId, $linkId),
            'placements' => $placements->list($tenantId, $linkId)]);
    }

    public function show(): JsonResponse
    {
        try {
            $vendor = $this->vendorService->findOneById(
                $this->vendorID,
                with: ['translations']
            );

            return $this->successResponse(new VendorResource($vendor));
        } catch (\Exception $e) {
            return $this->errorResponse(
                [$e->getMessage()],
                __('vendor::app.vendor.vendors.not-found'),
                404
            );
        }
    }

    public function update(UpdateVendorRequest $request): JsonResponse
    {
        try {
            $this->vendorService->updateOne($request->validated(), $this->vendorID);

            return $this->messageResponse(
                __('vendor::app.vendor.vendors.updated-successfully'),
                true,
                200
            );
        } catch (\Exception $e) {
            return $this->errorResponse(
                [$e->getMessage()],
                __('vendor::app.vendor.vendors.updated-failed'),
                500
            );
        }
    }
}
