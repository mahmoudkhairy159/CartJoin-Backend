<?php

declare(strict_types=1);

namespace Modules\Vendor\App\Http\Controllers\Tenant;

use App\Http\Controllers\Controller;
use App\Traits\ApiResponseTrait;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Modules\Vendor\App\Contracts\VendorAddressServiceInterface;
use Modules\Vendor\App\resources\Admin\VendorAddress\VendorAddressCollection;
use Modules\Vendor\App\resources\Admin\VendorAddress\VendorAddressResource;

/**
 * Tenant-side (tenant-api guard) read-only access to vendor addresses.
 *
 * A tenant can only see addresses that either are explicitly scoped to it
 * (vendor_addresses.tenant_id) or belong to a vendor approved on its
 * marketplace (tenant_vendors.status = approved). Cross-tenant access maps
 * to a 404, never a 403 (Constitution Principle I).
 */
class VendorAddressController extends Controller
{
    use ApiResponseTrait;

    protected string $guard;

    protected array $_config;

    protected ?int $tenantID;

    public function __construct(
        protected VendorAddressServiceInterface $vendorAddressService
    ) {
        $this->guard = 'tenant-api';

        Auth::setDefaultDriver($this->guard);
        $this->_config = request('_config') ?? [];
        $this->tenantID = Auth::guard('tenant-api')->user()?->tenant_id;

        $this->middleware('auth:'.$this->guard);
        $this->middleware(['tenantPermission:tenant-vendors.show'])->only(['index', 'show']);
    }

    public function index(Request $request): JsonResponse
    {
        try {
            $data = $this->vendorAddressService->listByTenantId(
                $this->tenantID,
                $request->only(['search', 'vendorId', 'type', 'countryId']),
                // Eager-load translations so `vendor.name` display avoids an N+1.
                with: ['vendor.translations'],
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
            $address = $this->vendorAddressService->findOneByTenantId($this->tenantID, $id, ['vendor.translations']);

            return $this->successResponse(new VendorAddressResource($address));
        } catch (\Exception $e) {
            return $this->errorResponse(
                [$e->getMessage()],
                __('vendor::app.tenant.vendors.not-found'),
                404
            );
        }
    }
}
