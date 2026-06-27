<?php

declare(strict_types=1);

namespace Modules\Vendor\App\Http\Controllers\Admin;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Modules\BaseModule\App\Http\Controllers\BaseController;
use Modules\Vendor\App\Contracts\TenantVendorServiceInterface;
use Modules\Vendor\App\Http\Requests\Admin\TenantVendor\UpdateTenantVendorCommissionRequest;
use Modules\Vendor\App\Http\Requests\Admin\TenantVendor\UpdateTenantVendorStatusRequest;
use Modules\Vendor\App\resources\Admin\TenantVendor\TenantVendorCollection;
use Modules\Vendor\App\resources\Admin\TenantVendor\TenantVendorResource;

/**
 * Platform-admin management of the tenant↔vendor marketplace association.
 *
 * The admin guard is global (not tenant-scoped), so status transitions and
 * commission updates are applied without tenant scoping here.
 */
class TenantVendorController extends BaseController
{
    protected string $guard;

    protected array $_config;

    public function __construct(
        protected TenantVendorServiceInterface $tenantVendorService
    ) {
        $this->guard = 'admin-api';

        Auth::setDefaultDriver($this->guard);
        $this->_config = request('_config') ?? [];

        $this->middleware('auth:'.$this->guard);
        $this->middleware(['permission:tenant-vendors.show'])->only(['index', 'show']);
        $this->middleware(['permission:tenant-vendors.approve'])->only(['approve']);
        $this->middleware(['permission:tenant-vendors.suspend'])->only(['suspend', 'markPending']);
        $this->middleware(['permission:tenant-vendors.reject'])->only(['reject']);
        $this->middleware(['permission:tenant-vendors.commission-update'])->only(['updateCommission']);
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

    protected function indexFilters(Request $request): array
    {
        return $request->only(['search', 'status', 'tenantId', 'vendorId']);
    }

    protected function indexWith(): array
    {
        return ['tenant', 'vendor'];
    }

    protected function showWith(): array
    {
        return ['tenant', 'vendor'];
    }

    protected function notFoundMessage(): string
    {
        return __('vendor::app.admin.tenant_vendors.not-found');
    }

    public function index(Request $request): JsonResponse
    {
        return $this->handleIndex($request);
    }

    public function show(int $id): JsonResponse
    {
        return $this->handleShow($id);
    }

    public function approve(UpdateTenantVendorStatusRequest $request, int $id): JsonResponse
    {
        try {
            $this->tenantVendorService->approve($id);

            return $this->messageResponse(
                __('vendor::app.admin.tenant_vendors.approved-successfully'),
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
            $this->tenantVendorService->suspend($id);

            return $this->messageResponse(
                __('vendor::app.admin.tenant_vendors.suspended-successfully'),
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
            $this->tenantVendorService->reject($id);

            return $this->messageResponse(
                __('vendor::app.admin.tenant_vendors.rejected-successfully'),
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
            $this->tenantVendorService->markPending($id);

            return $this->messageResponse(
                __('vendor::app.admin.tenant_vendors.pending-successfully'),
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
            $this->tenantVendorService->updateCommission(
                $id,
                (float) $request->input('commission_percentage')
            );

            return $this->messageResponse(
                __('vendor::app.admin.tenant_vendors.commission-updated-successfully'),
                true,
                200
            );
        } catch (\Exception $e) {
            return $this->handleNotFoundException($e);
        }
    }
}
