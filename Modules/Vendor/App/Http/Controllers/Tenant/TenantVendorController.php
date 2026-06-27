<?php

declare(strict_types=1);

namespace Modules\Vendor\App\Http\Controllers\Tenant;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Modules\BaseModule\App\Http\Controllers\BaseController;
use Modules\Vendor\App\Contracts\TenantVendorServiceInterface;
use Modules\Vendor\App\Http\Requests\Tenant\TenantVendor\UpdateTenantVendorCommissionRequest;
use Modules\Vendor\App\Http\Requests\Tenant\TenantVendor\UpdateTenantVendorStatusRequest;
use Modules\Vendor\App\resources\Tenant\TenantVendor\TenantVendorCollection;
use Modules\Vendor\App\resources\Tenant\TenantVendor\TenantVendorResource;

/**
 * Tenant-side management of vendors approved onto the tenant's marketplace.
 *
 * Every query and mutation is force-scoped to the authenticated tenant
 * (tenant_id from auth context, never the body). Cross-tenant access maps
 * to a 404, never a 403 (Constitution Principle I).
 */
class TenantVendorController extends BaseController
{
    protected string $guard;

    protected array $_config;

    /**
     * Authenticated tenant admin's tenant_id. Derived from the resolved auth
     * context, never the request body.
     */
    protected ?int $tenantID;

    public function __construct(
        protected TenantVendorServiceInterface $tenantVendorService
    ) {
        $this->guard = 'tenant-api';

        Auth::setDefaultDriver($this->guard);
        $this->_config = request('_config') ?? [];
        $this->tenantID = Auth::guard('tenant-api')->user()?->tenant_id;

        $this->middleware('auth:'.$this->guard);
        $this->middleware(['tenantPermission:tenant-vendors.show'])->only(['index', 'show']);
        $this->middleware(['tenantPermission:tenant-vendors.approve'])->only(['approve']);
        $this->middleware(['tenantPermission:tenant-vendors.suspend'])->only(['suspend', 'markPending']);
        $this->middleware(['tenantPermission:tenant-vendors.reject'])->only(['reject']);
        $this->middleware(['tenantPermission:tenant-vendors.commission-update'])->only(['updateCommission']);
    }

    protected function getService(): TenantVendorServiceInterface
    {
        return $this->tenantVendorService;
    }

    protected function resourceClass(): string
    {
        return TenantVendorResource::class;
    }

    protected function collectionClass(): string
    {
        return TenantVendorCollection::class;
    }

    protected function notFoundMessage(): string
    {
        return __('vendor::app.tenant.vendors.not-found');
    }

    public function index(Request $request): JsonResponse
    {
        try {
            $filters = $request->only(['search', 'status', 'vendorId']);
            $data = $this->tenantVendorService->listByTenantId(
                $this->tenantID,
                $filters,
                with: ['vendor'],
                perPage: (int) $request->get('per_page', config('app.pagination.per_page'))
            );

            return $this->successResponse(new TenantVendorCollection($data));
        } catch (\Exception $e) {
            return $this->internalServerErrorResponse($e);
        }
    }

    public function show(int $id): JsonResponse
    {
        try {
            $association = $this->tenantVendorService->findOneByTenantId($this->tenantID, $id, ['vendor']);

            return $this->successResponse(new TenantVendorResource($association));
        } catch (\Exception $e) {
            return $this->handleNotFoundException($e);
        }
    }

    public function approve(UpdateTenantVendorStatusRequest $request, int $id): JsonResponse
    {
        try {
            $this->tenantVendorService->findOneByTenantId($this->tenantID, $id);
            $this->tenantVendorService->approve($id);

            return $this->messageResponse(
                __('vendor::app.tenant.vendors.approved-successfully'),
                true,
                200
            );
        } catch (\Exception $e) {
            return $this->handleNotFoundException($e);
        }
    }

    public function suspend(UpdateTenantVendorStatusRequest $request, int $id): JsonResponse
    {
        try {
            $this->tenantVendorService->findOneByTenantId($this->tenantID, $id);
            $this->tenantVendorService->suspend($id);

            return $this->messageResponse(
                __('vendor::app.tenant.vendors.suspended-successfully'),
                true,
                200
            );
        } catch (\Exception $e) {
            return $this->handleNotFoundException($e);
        }
    }

    public function reject(UpdateTenantVendorStatusRequest $request, int $id): JsonResponse
    {
        try {
            $this->tenantVendorService->findOneByTenantId($this->tenantID, $id);
            $this->tenantVendorService->reject($id);

            return $this->messageResponse(
                __('vendor::app.tenant.vendors.rejected-successfully'),
                true,
                200
            );
        } catch (\Exception $e) {
            return $this->handleNotFoundException($e);
        }
    }

    public function markPending(UpdateTenantVendorStatusRequest $request, int $id): JsonResponse
    {
        try {
            $this->tenantVendorService->findOneByTenantId($this->tenantID, $id);
            $this->tenantVendorService->markPending($id);

            return $this->messageResponse(
                __('vendor::app.tenant.vendors.approved-successfully'),
                true,
                200
            );
        } catch (\Exception $e) {
            return $this->handleNotFoundException($e);
        }
    }

    public function updateCommission(UpdateTenantVendorCommissionRequest $request, int $id): JsonResponse
    {
        try {
            $this->tenantVendorService->findOneByTenantId($this->tenantID, $id);
            $this->tenantVendorService->updateCommission(
                $id,
                (float) $request->input('commission_percentage')
            );

            return $this->messageResponse(
                __('vendor::app.tenant.vendors.commission-updated-successfully'),
                true,
                200
            );
        } catch (\Exception $e) {
            return $this->handleNotFoundException($e);
        }
    }
}
