<?php

declare(strict_types=1);

namespace Modules\TenantAdmin\App\Http\Controllers\Tenant;

use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Validation\ValidationException;
use App\Contracts\Tenancy\TenantContextInterface;
use App\Http\Controllers\Controller;
use App\Support\AdminDropdown;
use App\Traits\ApiResponseTrait;
use Exception;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Auth;
use Modules\TenantAdmin\App\Contracts\TenantRoleServiceInterface;
use Modules\TenantAdmin\App\Exceptions\TenantRoleInUseException;
use Modules\TenantAdmin\App\Exceptions\TenantRolePrivilegeDeniedException;
use Modules\TenantAdmin\App\Http\Requests\Tenant\TenantRole\StoreTenantRoleRequest;
use Modules\TenantAdmin\App\Http\Requests\Tenant\TenantRole\UpdateTenantRoleRequest;
use Modules\TenantAdmin\App\Models\TenantAdmin;
use Modules\TenantAdmin\App\resources\Tenant\TenantRole\BaseTenantRoleDropdownCollection;
use Modules\TenantAdmin\App\resources\Tenant\TenantRole\TenantRoleCollection;
use Modules\TenantAdmin\App\resources\Tenant\TenantRole\TenantRoleResource;

class TenantRoleController extends Controller
{
    use ApiResponseTrait;

    protected string $guard;

    protected array $_config;

    public function __construct(
        protected TenantRoleServiceInterface $tenantRoleService
    ) {
        $this->guard = 'tenant-api';

        Auth::setDefaultDriver($this->guard);
        $this->_config = request('_config') ?? [];
        $this->middleware('auth:'.$this->guard);
        $this->middleware(['tenantPermission:tenant-roles.show'])->only(['index', 'listDropdown', 'getAllWithoutPagination', 'show']);
        // GAP-001: Tenant Owner/Admin can create and manage their own roles.
        $this->middleware(['tenantPermission:tenant-roles.create'])->only(['store']);
        $this->middleware(['tenantPermission:tenant-roles.update'])->only(['update']);
        $this->middleware(['tenantPermission:tenant-roles.destroy'])->only(['destroy']);
    }

    public function index(): JsonResponse
    {
        try {
            $perPage = (int) request()->get('per_page', config('app.pagination.per_page'));
            $filters = array_merge(request()->only(['search']), ['tenantId' => $this->tenantId()]);
            $with = [];
            $selected = [];
            $withCount = ['tenantAdmins'];
            $data = $this->tenantRoleService->getAll($filters, $with, $selected, withCount: $withCount, perPage: $perPage);

            return $this->successResponse(new TenantRoleCollection($data));
        } catch (Exception $e) {
            return $this->errorResponse(
                [$e->getMessage()],
                __('basemodule::app.something-went-wrong'),
                500
            );
        }
    }

    public function listDropdown(): JsonResponse
    {
        try {
            $perPage = AdminDropdown::perPageFromRequestDefault(10);
            // REQ-028-002: scope the dropdown to the acting tenant.
            $filters = array_merge(request()->only(['search']), ['tenantId' => $this->tenantId()]);
            $with = [];
            $selected = ['id'];
            $withCount = [];
            $data = $this->tenantRoleService->getAll($filters, $with, $selected, withCount: $withCount, perPage: $perPage);

            return $this->successResponse(new BaseTenantRoleDropdownCollection($data));
        } catch (Exception $e) {
            return $this->errorResponse(
                [$e->getMessage()],
                __('basemodule::app.something-went-wrong'),
                500
            );
        }
    }

    public function getAllWithoutPagination(): JsonResponse
    {
        try {
            // REQ-028-002: scope the unpaged list to the acting tenant.
            $filters = array_merge(request()->only(['search']), ['tenantId' => $this->tenantId()]);
            $with = [];
            $selected = [];
            $withCount = ['tenantAdmins'];
            $data = $this->tenantRoleService->getAll($filters, $with, $selected,
                perPage: AdminDropdown::perPageFromRequest(), withCount: $withCount);

            return $this->successResponse(TenantRoleResource::collection($data));
        } catch (Exception $e) {
            return $this->errorResponse(
                [],
                __('basemodule::app.something-went-wrong'),
                500
            );
        }
    }

    public function show(int $id): JsonResponse
    {
        try {
            $data = $this->tenantRoleService->findOneById($id, ['tenantAdmins' => function ($query) {
                $query->where('tenant_id', app(TenantContextInterface::class)->id());
            }]);

            // REQ-028-002: a role belonging to another tenant returns 404
            // (never 403) — cross-tenant existence cannot be enumerated.
            if ((int) $data->tenant_id !== $this->tenantId()) {
                return $this->errorResponse(
                    [],
                    __('basemodule::app.not-found'),
                    404
                );
            }

            return $this->successResponse(new TenantRoleResource($data));
        } catch (Exception $e) {
            return $this->errorResponse(
                [],
                __('basemodule::app.not-found'),
                404
            );
        }
    }

    /**
     * GAP-001: create a role scoped to the authenticated tenant.
     * `tenant_id` is never accepted from the body (Constitution Principle I)
     * — TenantRole::creating() (BelongsToCurrentTenant) stamps it from the
     * resolved tenant context. $actor() enforces the grant-ceiling policy
     * (a tenant admin cannot grant a permission it does not hold).
     */
    public function store(StoreTenantRoleRequest $request): JsonResponse
    {
        try {
            $this->tenantRoleService->createOne($request->validated(), $this->actor());

            return $this->messageResponse(__('tenantadmin::app.tenant.tenant-roles.created-successfully'), true, 201);
        } catch (TenantRolePrivilegeDeniedException $e) {
            return $this->errorResponse([], $e->getMessage(), 403);
        } catch (ValidationException|AuthorizationException $e) {
            throw $e;
        } catch (Exception $e) {
            return $this->errorResponse(
                [$e->getMessage()],
                __('basemodule::app.something-went-wrong'),
                500
            );
        }
    }

    /**
     * GAP-001: $tenantId enforces ownership (a cross-tenant id 404s, never
     * 403 — Constitution Principle I) and $actor() enforces the grant-ceiling
     * policy, both at the Service layer.
     */
    public function update(UpdateTenantRoleRequest $request, int $id): JsonResponse
    {
        try {
            $this->tenantRoleService->updateOne($request->validated(), $id, $this->tenantId(), $this->actor());

            return $this->messageResponse(__('tenantadmin::app.tenant.tenant-roles.updated-successfully'), true, 200);
        } catch (TenantRolePrivilegeDeniedException $e) {
            return $this->errorResponse([], $e->getMessage(), 403);
        } catch (TenantRoleInUseException $e) {
            return $this->errorResponse([], $e->getMessage(), 409);
        } catch (ValidationException|AuthorizationException $e) {
            throw $e;
        } catch (Exception $e) {
            return $this->errorResponse(
                [],
                __('basemodule::app.not-found'),
                404
            );
        }
    }

    /**
     * GAP-001: $tenantId enforces ownership at the Service layer. A role
     * still assigned to tenant admins cannot be deleted (TenantRoleInUseException).
     */
    public function destroy(int $id): JsonResponse
    {
        try {
            $this->tenantRoleService->deleteOne($id, $this->tenantId(), $this->actor());

            return $this->messageResponse(__('tenantadmin::app.tenant.tenant-roles.deleted-successfully'), true, 200);
        } catch (TenantRoleInUseException $e) {
            return $this->messageResponse($e->getMessage(), false, 400);
        } catch (TenantRolePrivilegeDeniedException $e) {
            return $this->errorResponse([], $e->getMessage(), 403);
        } catch (AuthorizationException $e) {
            throw $e;
        } catch (Exception $e) {
            return $this->errorResponse(
                [],
                __('basemodule::app.not-found'),
                404
            );
        }
    }

    private function tenantId(): int
    {
        return (int) app(TenantContextInterface::class)->id();
    }

    /**
     * The authenticated tenant admin, used by TenantRolePrivilegePolicy to
     * enforce the grant-ceiling (GAP-001). Never null on this authenticated
     * surface, but typed nullable to satisfy the shared Service signature.
     */
    private function actor(): ?TenantAdmin
    {
        $user = Auth::guard($this->guard)->user();

        return $user instanceof TenantAdmin ? $user : null;
    }
}
