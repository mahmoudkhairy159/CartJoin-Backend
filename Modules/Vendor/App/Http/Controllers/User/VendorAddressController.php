<?php

declare(strict_types=1);

namespace Modules\Vendor\App\Http\Controllers\User;

use App\Contracts\Tenancy\TenantContextInterface;
use App\Http\Controllers\Controller;
use App\Traits\ApiResponseTrait;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Modules\Vendor\App\Contracts\VendorAddressServiceInterface;
use Modules\Vendor\App\resources\User\VendorAddress\VendorAddressCollection;
use Modules\Vendor\App\resources\User\VendorAddress\VendorAddressResource;

/**
 * Storefront-facing (user-api guard) read-only access to a vendor's public
 * addresses (warehouse/office/returns locations relevant to customers).
 *
 * Every read requires the address's vendor to be active AND approved for the
 * resolved tenant (TENANCY-001), and the address itself to be tenant-agnostic
 * or explicitly scoped to that tenant (TENANCY-002's rule, reused here).
 * Public for guests (storefront browsing) — no permission middleware.
 */
class VendorAddressController extends Controller
{
    use ApiResponseTrait;

    protected string $guard;

    public function __construct(
        protected VendorAddressServiceInterface $vendorAddressService
    ) {
        $this->guard = 'user-api';

        Auth::setDefaultDriver($this->guard);

        // No auth middleware — vendor pickup/branch addresses are part of the
        // public maker page guests browse (matching VendorController).
    }

    public function index(Request $request): JsonResponse
    {
        try {
            $tenantId = $this->resolvedTenantId();

            if ($tenantId === null) {
                return $this->errorResponse(
                    [],
                    __('vendor::app.admin.vendors.not-found'),
                    404
                );
            }

            $vendorId = $request->integer('vendor_id');
            if (! $vendorId) {
                return $this->errorResponse(
                    ['vendor_id' => ['The vendor_id query parameter is required.']],
                    __('basemodule::app.validation-error-message'),
                    422
                );
            }

            $data = $this->vendorAddressService->listPublicByVendorForTenant(
                $vendorId,
                $tenantId,
                $request->only(['search', 'type']),
                perPage: (int) $request->get('per_page', config('app.pagination.per_page'))
            );

            return $this->successResponse(new VendorAddressCollection($data));
        } catch (\Exception $e) {
            return $this->errorResponse(
                [$e->getMessage()],
                __('basemodule::app.something-went-wrong'),
                500
            );
        }
    }

    public function show(int $id): JsonResponse
    {
        try {
            $tenantId = $this->resolvedTenantId();

            if ($tenantId === null) {
                return $this->errorResponse(
                    [],
                    __('vendor::app.admin.vendors.not-found'),
                    404
                );
            }

            $address = $this->vendorAddressService->findOnePublicForTenant($id, $tenantId);

            return $this->successResponse(new VendorAddressResource($address));
        } catch (\Exception $e) {
            return $this->errorResponse(
                [$e->getMessage()],
                __('vendor::app.admin.vendors.not-found'),
                404
            );
        }
    }

    /**
     * Resolve the tenant id for storefront scoping via the canonical
     * TenantContext (never from the request body — Constitution Principle I).
     */
    protected function resolvedTenantId(): ?int
    {
        return app(TenantContextInterface::class)->id();
    }
}
