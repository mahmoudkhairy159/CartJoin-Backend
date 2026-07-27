<?php

declare(strict_types=1);

namespace Modules\Tenant\App\Http\Controllers\User;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Modules\BaseModule\App\Http\Controllers\BaseController;
use Modules\Tenant\App\Contracts\TenantBranchServiceInterface;
use Modules\Tenant\App\Http\Requests\User\TenantBranch\ScopedByTenantRequest;
use Modules\Tenant\App\resources\User\TenantBranch\TenantBranchCollection;
use Modules\Tenant\App\resources\User\TenantBranch\TenantBranchResource;

class TenantBranchController extends BaseController
{
    protected $_config;

    protected $guard;

    public function __construct(
        protected TenantBranchServiceInterface $branchService,
    ) {

        $this->guard = 'user-api';

        Auth::setDefaultDriver($this->guard);
        $this->_config = request('_config');
        // permissions
        $this->middleware('auth:'.$this->guard);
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
        return ['tenant', 'address'];
    }

    protected function showWith(): array
    {
        return ['tenant', 'address'];
    }

    protected function indexWithCount(): array
    {
        return ['tenant'];
    }

    protected function indexSelected(): array
    {
        return ['id', 'tenant_id'];
    }

    protected function showWithCount(): array
    {
        return ['tenant'];
    }

    protected function showSelected(): array
    {
        return ['id', 'tenant_id'];
    }

    protected function indexFilters(Request $request): array
    {
        return $request->only([
            'search',
            'tenantId',
            'tenant_id',
        ]);
    }

    /**
     * Display a listing of the resource.
     *
     * REQ-027-003: the public surface has no auth-resolved tenant context, so
     * the caller MUST supply a validated tenant identifier (tenant_id or code).
     * Only that tenant's branches are ever returned — never every tenant's
     * branches at once.
     */
    public function index(ScopedByTenantRequest $request): JsonResponse
    {
        $tenantId = $request->resolvedTenantId();
        if ($tenantId === null) {
            return $this->errorResponse(
                ['tenant_id' => [__('tenant::app.admin.tenant_branches.validation.tenant-required')]],
                __('basemodule::app.validation-error-message'),
                422
            );
        }

        try {
            $filters = array_merge(
                $request->only(['search']),
                ['tenant_id' => $tenantId]
            );
            $perPage = (int) $request->get('per_page', 10);
            $data = $this->branchService->getByTenantId(
                $tenantId,
                $filters,
                $this->indexWith(),
                $this->indexSelected(),
                withCount: $this->indexWithCount(),
                perPage: $perPage
            );

            return $this->successResponse(new TenantBranchCollection($data));
        } catch (\Exception $e) {
            return $this->internalServerErrorResponse($e);
        }
    }

    /**
     * Show the specified resource.
     *
     * REQ-027-003: scoped to the requested tenant — a branch belonging to a
     * different tenant resolves to null and is reported as 404 (never 403,
     * which would leak that the branch exists).
     */
    public function show($id, ScopedByTenantRequest $request): JsonResponse
    {
        $tenantId = $request->resolvedTenantId();
        if ($tenantId === null) {
            return $this->errorResponse(
                ['tenant_id' => [__('tenant::app.admin.tenant_branches.validation.tenant-required')]],
                __('basemodule::app.validation-error-message'),
                422
            );
        }

        try {
            $data = $this->branchService->findOneByTenantId(
                $tenantId,
                (int) $id,
                $this->showWith(),
                $this->showSelected(),
                withCount: $this->showWithCount()
            );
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

    /**
     * Display branches scoped to a single tenant (storefront browsing).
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
