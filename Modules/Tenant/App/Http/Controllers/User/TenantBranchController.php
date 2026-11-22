<?php

declare(strict_types=1);

namespace Modules\Tenant\App\Http\Controllers\User;

use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Auth;
use Modules\BaseModule\App\Http\Controllers\BaseController;
use Modules\Tenant\App\Contracts\TenantBranchServiceInterface;
use Modules\Tenant\App\Enums\TenantBranchStatus;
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
        // BUG-001: this is a public storefront surface (store discovery /
        // pickup-location browsing). It must not require authentication —
        // guests resolve their tenant the same way logged-in customers do,
        // through the canonical StorefrontTenantResolver run by
        // InitializeCurrentTenant (see ScopedByTenantRequest::resolvedTenantId()).
        // No auth:user-api middleware here; an authenticated customer's token
        // is still honored (Auth::guard('user-api')->check() picks it up) but
        // is never required.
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
        return [
            'tenant.translations',
            'address',
            'address.translations',
            'address.city.translations',
            'address.state.translations',
            'address.country.translations',
            'translations',
        ];
    }

    protected function showWith(): array
    {
        return [
            'tenant.translations',
            'address',
            'address.translations',
            'address.city.translations',
            'address.state.translations',
            'address.country.translations',
            'translations',
        ];
    }

    protected function indexWithCount(): array
    {
        return [];
    }

    protected function indexSelected(): array
    {
        return [
            'id',
            'tenant_id',
            'status',
            'default_for_tenant_id',
            'is_pickup_point',
            'working_hours',
            'phone',
            'email',
            'created_at',
            'updated_at',
        ];
    }

    protected function showWithCount(): array
    {
        return [];
    }

    protected function showSelected(): array
    {
        return [];
    }

    /**
     * Display a listing of the resource.
     *
     * BUG-001: the tenant is resolved from canonical storefront context
     * (guest subdomain/header, or an authenticated customer's claim) — never
     * from a query selector. Only that tenant's branches are ever returned —
     * never every tenant's branches at once.
     */
    public function index(ScopedByTenantRequest $request): JsonResponse
    {
        $tenantId = $request->resolvedTenantId();
        if ($tenantId === null) {
            // BUG-001: an unresolvable tenant is never distinguishable from a
            // not-found resource on the public surface (never leak selector
            // validity via a different status code).
            return $this->errorResponse(
                [],
                __('basemodule::app.not-found'),
                404
            );
        }

        try {
            $filters = array_merge(
                $request->only(['search']),
                ['tenant_id' => $tenantId, 'status' => TenantBranchStatus::ACTIVE->value]
            );
            $perPage = (int) $request->get('per_page', 10);
            $data = $this->branchService->getByTenantId(
                (int) $tenantId,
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
    public function show(int|string $id, ScopedByTenantRequest $request): JsonResponse
    {
        $tenantId = $request->resolvedTenantId();
        if ($tenantId === null) {
            // BUG-001: same 404-only contract as index() — see note above.
            return $this->errorResponse(
                [],
                __('basemodule::app.not-found'),
                404
            );
        }

        try {
            $data = $this->branchService->findOneByTenantId(
                (int) $tenantId,
                (int) $id,
                $this->showWith(),
                $this->showSelected(),
                withCount: $this->showWithCount(),
                status: TenantBranchStatus::ACTIVE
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
}
