<?php

declare(strict_types=1);

namespace Modules\Vendor\App\Http\Controllers\User;

use App\Contracts\Tenancy\TenantContextInterface;
use App\Http\Controllers\Controller;
use App\Traits\ApiResponseTrait;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Modules\Vendor\App\Contracts\VendorServiceInterface;
use Modules\Vendor\App\resources\User\Vendor\VendorCollection;
use Modules\Vendor\App\resources\User\Vendor\VendorResource;

/**
 * Storefront-facing (user-api guard) read-only vendor browsing.
 *
 * Customers see only vendors that are active AND have an `approved`
 * `tenant_vendors` relationship with the resolved tenant (TENANCY-001) — a
 * global-active-only vendor, or one approved on a different tenant, resolves
 * as not-found here.
 */
class VendorController extends Controller
{
    use ApiResponseTrait;

    protected string $guard;

    public function __construct(
        protected VendorServiceInterface $vendorService
    ) {
        $this->guard = 'user-api';

        Auth::setDefaultDriver($this->guard);
        // No auth middleware — storefront browsing is public (guests allowed),
        // matching the Storefront module's contract. The guard stays the
        // default driver so authenticated calls still resolve their tenant.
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

            $data = $this->vendorService->listApprovedForTenant(
                $tenantId,
                $request->only(['search']),
                with: ['translations'],
                perPage: (int) $request->get('per_page', config('app.pagination.per_page'))
            );

            return $this->successResponse(new VendorCollection($data));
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

            $vendor = $this->vendorService->findOneApprovedForTenant($id, $tenantId, with: ['translations']);

            $vendor->setAttribute('public_fulfillment', app(\Modules\Vendor\App\Services\VendorFulfillment::class)->publicSchedule($tenantId, (int) $vendor->id));

            return $this->successResponse(new VendorResource($vendor));
        } catch (\Exception $e) {
            return $this->errorResponse(
                [$e->getMessage()],
                __('vendor::app.admin.vendors.not-found'),
                404
            );
        }
    }

    public function getBySlug(string $slug): JsonResponse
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

            $vendor = $this->vendorService->findBySlugApprovedForTenant($slug, $tenantId, with: ['translations']);
            $vendor->setAttribute('public_fulfillment', app(\Modules\Vendor\App\Services\VendorFulfillment::class)->publicSchedule($tenantId, (int) $vendor->id));

            return $this->successResponse(new VendorResource($vendor));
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
