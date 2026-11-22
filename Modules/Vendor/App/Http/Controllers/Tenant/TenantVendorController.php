<?php

declare(strict_types=1);

namespace Modules\Vendor\App\Http\Controllers\Tenant;

use App\Contracts\Tenancy\TenantContextInterface;
use App\Exceptions\Tenancy\TenantContextMissing;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Modules\BaseModule\App\Http\Controllers\BaseController;
use Modules\Vendor\App\Contracts\TenantVendorServiceInterface;
use Modules\Vendor\App\Exceptions\InvalidTenantVendorTransitionException;
use Modules\Vendor\App\Http\Requests\Tenant\TenantVendor\UpdateTenantVendorCommissionRequest;
use Modules\Vendor\App\Http\Requests\Tenant\TenantVendor\UpdateTenantVendorStatusRequest;
use Modules\Vendor\App\Http\Requests\Tenant\UpdateVendorFulfillmentRequest;
use Modules\Vendor\App\Services\VendorFulfillment;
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

    public function __construct(
        protected TenantVendorServiceInterface $tenantVendorService
    ) {
        $this->guard = 'tenant-api';

        Auth::setDefaultDriver($this->guard);
        $this->_config = request('_config') ?? [];

        $this->middleware('auth:'.$this->guard);
        $this->middleware(['tenantPermission:tenant-vendors.show'])->only(['index', 'show']);
        $this->middleware(['tenantPermission:tenant-vendors.approve'])->only(['approve']);
        $this->middleware(['tenantPermission:tenant-vendors.suspend'])->only(['suspend']);
        $this->middleware(['tenantPermission:tenant-vendors.pending'])->only(['markPending']);
        $this->middleware(['tenantPermission:tenant-vendors.reject'])->only(['reject']);
        $this->middleware(['tenantPermission:tenant-vendors.commission-update'])->only(['updateCommission']);
        $this->middleware('tenantPermission:tenant-vendors.show')->only('fulfillment');
        $this->middleware('tenantPermission:tenant-vendors.fulfillment-update')->only('updateFulfillment');
    }

    public function fulfillment(int $id, VendorFulfillment $service): JsonResponse
    {
        return $this->successResponse($service->settings($this->resolvedTenantId(), $id));
    }

    public function updateFulfillment(UpdateVendorFulfillmentRequest $request, int $id, VendorFulfillment $service): JsonResponse
    {
        return $this->successResponse($service->replace($this->resolvedTenantId(), $id, $request->validated()));
    }

    /**
     * Resolve the authenticated tenant's ID from the active guard.
     * Called within action methods — after auth middleware has run.
     */
    protected function resolvedTenantId(): int
    {
        $tenantId = app(TenantContextInterface::class)->id();

        if ($tenantId === null) {
            throw new TenantContextMissing(static::class);
        }

        return $tenantId;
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

    /**
     * @return list<string>
     */
    protected function indexSortableColumns(): array
    {
        return [
            ...parent::indexSortableColumns(),
            'status',
        ];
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
                $this->resolvedTenantId(),
                $filters,
                // Eager-load translations so `vendor.name` display avoids an N+1
                // (REQ-030-006 — name is translatable, lives on vendor_translations).
                with: ['vendor.translations'],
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
            $association = $this->tenantVendorService->findOneByTenantId($this->resolvedTenantId(), $id, ['vendor.translations']);

            return $this->successResponse(new TenantVendorResource($association));
        } catch (\Exception $e) {
            return $this->handleNotFoundException($e);
        }
    }

    /**
     * Run a tenant-scoped status transition: scope-check first (404 on miss),
     * then transition (422 for an illegal edge, 200 on success).
     */
    protected function handleTransition(int $id, \Closure $action, string $successMessage): JsonResponse
    {
        try {
            $this->tenantVendorService->findOneByTenantId($this->resolvedTenantId(), $id);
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
            $id,
            fn () => $this->tenantVendorService->approve($id),
            __('vendor::app.tenant.vendors.approved-successfully')
        );
    }

    public function suspend(UpdateTenantVendorStatusRequest $request, int $id): JsonResponse
    {
        return $this->handleTransition(
            $id,
            fn () => $this->tenantVendorService->suspend($id),
            __('vendor::app.tenant.vendors.suspended-successfully')
        );
    }

    public function reject(UpdateTenantVendorStatusRequest $request, int $id): JsonResponse
    {
        return $this->handleTransition(
            $id,
            fn () => $this->tenantVendorService->reject($id),
            __('vendor::app.tenant.vendors.rejected-successfully')
        );
    }

    public function markPending(UpdateTenantVendorStatusRequest $request, int $id): JsonResponse
    {
        return $this->handleTransition(
            $id,
            fn () => $this->tenantVendorService->markPending($id),
            __('vendor::app.admin.tenant_vendors.pending-successfully')
        );
    }

    public function updateCommission(UpdateTenantVendorCommissionRequest $request, int $id): JsonResponse
    {
        try {
            $this->tenantVendorService->findOneByTenantId($this->resolvedTenantId(), $id);
            $this->tenantVendorService->updateCommission(
                $id,
                (string) $request->validated('commission_percentage')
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
