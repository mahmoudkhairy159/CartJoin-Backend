<?php

declare(strict_types=1);

namespace Modules\Tenant\App\Http\Controllers\Tenant;

use App\Contracts\Tenancy\TenantContextInterface;
use App\Support\ApiPagination;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Modules\BaseModule\App\Http\Controllers\BaseController;
use Modules\Tenant\App\Contracts\TenantBranchServiceInterface;
use Modules\Tenant\App\Enums\TenantBranchStatus;
use Modules\Tenant\App\Exceptions\BranchLifecycleConflict;
use Modules\Tenant\App\Http\Controllers\Concerns\HandlesTenantBranchLifecycle;
use Modules\Tenant\App\Http\Requests\Tenant\TenantBranch\StoreTenantBranchRequest;
use Modules\Tenant\App\Http\Requests\Tenant\TenantBranch\UpdateTenantBranchRequest;
use Modules\Tenant\App\resources\Tenant\TenantBranch\TenantBranchCollection;
use Modules\Tenant\App\resources\Tenant\TenantBranch\TenantBranchResource;

class TenantBranchController extends BaseController
{
    use HandlesTenantBranchLifecycle;
    protected $_config;

    protected $guard;

    public function __construct(
        protected TenantBranchServiceInterface $branchService,
        private readonly TenantContextInterface $tenantContext,
    ) {

        $this->guard = 'tenant-api';
        Auth::setDefaultDriver($this->guard);
        $this->_config = request('_config');

        // permissions
        $this->middleware('auth:'.$this->guard);
        $this->middleware('tenantPermission:tenant-branches.show')->only(['index', 'show', 'removalPreview']);
        $this->middleware('tenantPermission:tenant-branches.create')->only(['store']);
        $this->middleware('tenantPermission:tenant-branches.update')->only(['update']);
        $this->middleware('tenantPermission:tenant-branches.lifecycle')->only(['transition']);
        $this->middleware('tenantPermission:tenant-branches.destroy')->only(['destroy']);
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

    /**
     * @return list<string>
     */
    protected function indexSortableColumns(): array
    {
        return [
            ...parent::indexSortableColumns(),
            'email',
            'phone',
        ];
    }

    protected function indexWith(): array
    {
        return [
            'address',
            'address.translations',
            'address.city.translations',
            'address.state.translations',
            'address.country.translations',
            'createdBy',
            'updatedBy',
            'translations',
        ];
    }

    protected function indexWithCount(): array
    {
        // MorphTo withCount mutates the parent model table to laravel_reserved_N.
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
            'created_by_id',
            'created_by_type',
            'updated_by_id',
            'updated_by_type',
            'created_at',
            'updated_at',
        ];
    }

    protected function showWith(): array
    {
        return [
            'address',
            'address.translations',
            'address.city.translations',
            'address.state.translations',
            'address.country.translations',
            'createdBy',
            'updatedBy',
            'translations',
        ];
    }

    protected function showSelected(): array
    {
        return [];
    }

    protected function showWithCount(): array
    {
        return [];
    }

    /**
     * Force the tenant scope on the index filter set: only the acting
     * tenant's branches are ever returned.
     */
    protected function indexFilters(Request $request): array
    {
        return array_merge($request->only(['search', 'createdBetween', 'createdBy', 'updatedBy']),
            $request->validate(['status' => ['sometimes', 'integer', Rule::enum(TenantBranchStatus::class)]]), [
            'tenant_id' => $this->tenantId(),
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
        $branches = $this->branchService->getByTenantId($this->tenantId(), $this->indexFilters($request),
            $this->indexWith(), $this->indexSelected(),
            sortBy: $this->indexSortBy($request), sortDirection: $this->indexSortDirection($request),
            perPage: ApiPagination::limit($request->query('per_page'), 10));

        return $this->successResponse(new TenantBranchCollection($branches));
    }

    public function store(StoreTenantBranchRequest $request): JsonResponse
    {
        try {
            $this->branchService->createOne($request->validated());

            return $this->messageResponse($this->createdMessage(), true, 201);
        } catch (ValidationException $exception) {
            return $this->errorResponse($exception->errors(), $exception->getMessage(), 422);
        }
    }

    /**
     * Show the specified resource — scoped to the acting tenant.
     */
    public function show(int|string $id): JsonResponse
    {
        try {
            $data = $this->branchService->findOneByTenantId($this->tenantId(), (int) $id, $this->showWith(), $this->showSelected(), withCount: $this->showWithCount());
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

    public function update(UpdateTenantBranchRequest $request, int|string $id): JsonResponse
    {
        try {
            // Scope the existence check to the acting tenant: a foreign-tenant
            // branch resolves to null and is reported as 404 (never 403).
            if (! $this->branchService->findOneByTenantId($this->tenantId(), (int) $id)) {
                return $this->errorResponse(
                    [],
                    __('basemodule::app.not-found'),
                    404
                );
            }

            $this->branchService->updateOne($request->validated(), (int) $id);

            return $this->messageResponse(
                __('tenant::app.tenant.tenant_branches.updated-successfully'),
                true,
                200
            );
        } catch (ValidationException $e) {
            return $this->errorResponse($e->errors(), $e->getMessage(), 422);
        } catch (\Exception $e) {
            return $this->handleNotFoundException($e);
        }
    }

    /**
     * Remove the specified resource — scoped to the acting tenant.
     */
    public function destroy(int|string $id): JsonResponse
    {
        try {
            if (! $this->branchService->findOneByTenantId($this->tenantId(), (int) $id)) {
                return $this->errorResponse(
                    [],
                    __('basemodule::app.not-found'),
                    404
                );
            }

            $deleted = $this->branchService->remove((int) $id, $this->tenantId(), Auth::guard($this->guard)->user());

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
        } catch (BranchLifecycleConflict $e) {
            return $this->errorResponse($e->blockers, $e->getMessage(), 409);
        } catch (\Exception $e) {
            return $this->handleNotFoundException($e);
        }
    }

    protected function lifecycleTenantId(): ?int
    {
        return $this->tenantId();
    }

    private function tenantId(): int
    {
        return (int) $this->tenantContext->id();
    }
}
