<?php

declare(strict_types=1);

namespace Modules\Tenant\App\Http\Controllers\Tenant;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Modules\BaseModule\App\Http\Controllers\BaseController;
use Modules\Tenant\App\Contracts\TenantBranchServiceInterface;
use Modules\Tenant\App\Http\Requests\Tenant\TenantBranch\StoreTenantBranchRequest;
use Modules\Tenant\App\Http\Requests\Tenant\TenantBranch\UpdateTenantBranchRequest;
use Modules\Tenant\App\resources\Tenant\TenantBranch\TenantBranchCollection;
use Modules\Tenant\App\resources\Tenant\TenantBranch\TenantBranchResource;

class TenantBranchController extends BaseController
{
    protected $_config;

    protected $guard;

    /**
     * The acting tenant's own tenant_id, resolved from guard context only.
     * Never read from the request body (tenant isolation rule).
     */
    protected $tenantId;

    public function __construct(
        protected TenantBranchServiceInterface $branchService,
    ) {

        $this->guard = 'tenant-api';
        $this->tenantId = Auth::guard($this->guard)->user()?->tenant_id;

        Auth::setDefaultDriver($this->guard);
        $this->_config = request('_config');

        // Make the tenant context available to downstream validation/services.
        // The Form Request uniqueness check reads request('tenant_id').
        request()->merge(['tenant_id' => $this->tenantId]);

        // permissions
        $this->middleware('auth:'.$this->guard);
        $this->middleware(['tenantPermission:my-tenant-management.show'])->only(['index', 'getByTenantId', 'show']);
        $this->middleware(['tenantPermission:my-tenant-management.store'])->only(['store']);
        $this->middleware(['tenantPermission:my-tenant-management.update'])->only(['update', 'show']);
        $this->middleware(['tenantPermission:my-tenant-management.destroy'])->only(['destroy']);
    }

    protected function getService(): TenantBranchServiceInterface
    {
        return $this->branchService;
    }

    protected function resourceClass(): string
    {
        return TenantBranchResource::class;
    }

    protected function collectionClass(): string
    {
        return TenantBranchCollection::class;
    }

    protected function indexWith(): array
    {
        return ['address', 'createdBy', 'updatedBy'];
    }

    protected function indexWithCount(): array
    {
        return ['createdBy', 'updatedBy'];
    }

    protected function indexSelected(): array
    {
        return ['id', 'tenant_id'];

    }

    protected function showWith(): array
    {
        return ['address', 'createdBy', 'updatedBy'];
    }

    protected function showSelected(): array
    {
        return ['id', 'tenant_id'];
    }

    protected function showWithCount(): array
    {
        return ['createdBy', 'updatedBy'];
    }

    /**
     * Force the tenant scope on the index filter set: only the acting
     * tenant's branches are ever returned.
     */
    protected function indexFilters(Request $request): array
    {
        return array_merge($request->only(['search', 'createdBetween', 'createdBy', 'updatedBy']), [
            'tenant_id' => $this->tenantId,
        ]);
    }

    protected function createdMessage(): string
    {
        return __('tenant::app.tenant.tenant_branches.created-successfully');
    }

    protected function updatedMessage(): string
    {
        return __('tenant::app.tenant.tenant_branches.updated-successfully');
    }

    protected function deletedMessage(): string
    {
        return __('tenant::app.tenant.tenant_branches.deleted-successfully');
    }

    /**
     * Display a listing of the resource (acting tenant's branches only).
     */
    public function index(Request $request): JsonResponse
    {
        return $this->handleIndex($request);
    }

    public function store(StoreTenantBranchRequest $request): JsonResponse
    {
        return $this->handleStore($request);
    }

    /**
     * Show the specified resource — scoped to the acting tenant.
     */
    public function show($id): JsonResponse
    {
        try {
            $data = $this->branchService->findOneByTenantId($this->tenantId, (int) $id, $this->showWith(), $this->showSelected(), withCount: $this->showWithCount());
            if (! $data) {
                return $this->errorResponse(
                    [],
                    __('basemodule::app.not-found'),
                    404
                );
            }

            return $this->successResponse(new TenantBranchResource($data));
        } catch (\Exception $e) {
            return $this->handleNotFoundException($e);
        }
    }

    public function update(UpdateTenantBranchRequest $request, $id): JsonResponse
    {
        try {
            // Scope the existence check to the acting tenant: a foreign-tenant
            // branch resolves to null and is reported as 404 (never 403).
            if (! $this->branchService->findOneByTenantId($this->tenantId, (int) $id)) {
                return $this->errorResponse(
                    [],
                    __('basemodule::app.not-found'),
                    404
                );
            }

            $this->branchService->updateOne($request->validated(), $id);

            return $this->messageResponse(
                __('tenant::app.tenant.tenant_branches.updated-successfully'),
                true,
                200
            );
        } catch (\Exception $e) {
            return $this->handleNotFoundException($e);
        }
    }

    /**
     * Remove the specified resource — scoped to the acting tenant.
     */
    public function destroy($id): JsonResponse
    {
        try {
            if (! $this->branchService->findOneByTenantId($this->tenantId, (int) $id)) {
                return $this->errorResponse(
                    [],
                    __('basemodule::app.not-found'),
                    404
                );
            }

            $deleted = $this->branchService->deleteOne($id);

            if (! $deleted) {
                return $this->messageResponse(
                    __('tenant::app.tenant.tenant_branches.deleted-failed'),
                    false,
                    400
                );
            }

            return $this->messageResponse(
                __('tenant::app.tenant.tenant_branches.deleted-successfully'),
                true,
                200
            );
        } catch (\Exception $e) {
            return $this->handleNotFoundException($e);
        }
    }

    /**
     * Display branches scoped to a specific tenant.
     */
    public function getByTenantId(Request $request, $tenantId)
    {
        try {
            $with = $this->indexWith();
            $withCount = $this->indexWithCount();
            $selected = $this->indexSelected();
            $filters = $this->indexFilters($request);
            $perPage = $request->get('per_page', 10);
            $data = $this->branchService->getByTenantId($tenantId, $filters, $with, $selected, withCount: $withCount, perPage: $perPage);

            return $this->successResponse(new TenantBranchCollection($data));
        } catch (\Exception $e) {
            return $this->internalServerErrorResponse($e);
        }
    }
}
