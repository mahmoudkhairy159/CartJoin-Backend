<?php

declare(strict_types=1);

namespace Modules\Vendor\App\Http\Controllers\Admin;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Modules\BaseModule\App\Http\Controllers\BaseController;
use Modules\Vendor\App\Contracts\TenantVendorServiceInterface;
use Modules\Vendor\App\Exceptions\InvalidTenantVendorTransitionException;
use Modules\Vendor\App\Http\Requests\Admin\TenantVendor\StoreTenantVendorRequest;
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
        $this->middleware(['permission:tenant-vendors.create'])->only(['store']);
        $this->middleware(['permission:tenant-vendors.approve'])->only(['approve']);
        $this->middleware(['permission:tenant-vendors.suspend'])->only(['suspend']);
        $this->middleware(['permission:tenant-vendors.pending'])->only(['markPending']);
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
        // Eager-load 'vendor.translations' (not just 'vendor') so displaying
        // `vendor.name` does not trigger a per-record translation query
        // (REQ-030-006 — name is translatable, lives on vendor_translations).
        return ['tenant', 'vendor.translations'];
    }

    protected function showWith(): array
    {
        return ['tenant', 'vendor.translations'];
    }

    protected function notFoundMessage(): string
    {
        return __('vendor::app.admin.tenant_vendors.not-found');
    }

    protected function createdMessage(): string
    {
        return __('vendor::app.admin.tenant_vendors.created-successfully');
    }

    public function index(Request $request): JsonResponse
    {
        return $this->handleIndex($request);
    }

    public function show(int $id): JsonResponse
    {
        return $this->handleShow($id);
    }

    public function store(StoreTenantVendorRequest $request): JsonResponse
    {
        try {
            $this->tenantVendorService->createOne($request->validated());

            return $this->messageResponse($this->createdMessage(), true, 201);
        } catch (\Exception $e) {
            // Duplicate association (SQLSTATE 23000) is surfaced as a 422 by the service.
            return $this->errorResponse([], $e->getMessage(), 422);
        }
    }

    /**
     * Run a status transition and map the outcome: 422 for an illegal edge,
     * 404 for a missing association, 200 on success.
     */
    protected function handleTransition(\Closure $action, string $successMessage): JsonResponse
    {
        try {
            $action();

            return $this->messageResponse($successMessage, true, 200);
        } catch (InvalidTenantVendorTransitionException $e) {
            return $this->errorResponse([], $e->getMessage(), 422);
        } catch (\Exception $e) {
            return $this->handleNotFoundException($e);
        }
    }

    public function approve(UpdateTenantVendorStatusRequest $request, int $id): JsonResponse
    {
        return $this->handleTransition(
            fn () => $this->tenantVendorService->approve($id),
            __('vendor::app.admin.tenant_vendors.approved-successfully')
        );
    }

    public function suspend(UpdateTenantVendorStatusRequest $request, int $id): JsonResponse
    {
        return $this->handleTransition(
            fn () => $this->tenantVendorService->suspend($id),
            __('vendor::app.admin.tenant_vendors.suspended-successfully')
        );
    }

    public function reject(UpdateTenantVendorStatusRequest $request, int $id): JsonResponse
    {
        return $this->handleTransition(
            fn () => $this->tenantVendorService->reject($id),
            __('vendor::app.admin.tenant_vendors.rejected-successfully')
        );
    }

    public function markPending(UpdateTenantVendorStatusRequest $request, int $id): JsonResponse
    {
        return $this->handleTransition(
            fn () => $this->tenantVendorService->markPending($id),
            __('vendor::app.admin.tenant_vendors.pending-successfully')
        );
    }

    public function updateCommission(UpdateTenantVendorCommissionRequest $request, int $id): JsonResponse
    {
        try {
            $this->tenantVendorService->updateCommission(
                $id,
                (string) $request->validated('commission_percentage')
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
