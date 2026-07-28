<?php

declare(strict_types=1);

namespace Modules\TenantAdmin\App\Http\Controllers\Tenant;

use App\Http\Controllers\Controller;
use App\Support\AdminDropdown;
use App\Traits\ApiResponseTrait;
use Exception;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Auth;
use Modules\TenantAdmin\App\Contracts\TenantRoleServiceInterface;
use Modules\TenantAdmin\App\resources\Tenant\TenantRole\BaseTenantRoleDropdownCollection;
use Modules\TenantAdmin\App\resources\Tenant\TenantRole\TenantRoleCollection;
use Modules\TenantAdmin\App\resources\Tenant\TenantRole\TenantRoleResource;

class TenantRoleController extends Controller
{
    use ApiResponseTrait;

    protected string $guard;

    protected array $_config;

    protected ?int $tenantId;

    public function __construct(
        protected TenantRoleServiceInterface $tenantRoleService
    ) {
        $this->guard = 'tenant-api';

        Auth::setDefaultDriver($this->guard);
        $this->_config = request('_config') ?? [];
        $this->tenantId = Auth::guard('tenant-api')->user()?->tenant_id;
        request()->merge(['tenant_id' => $this->tenantId]);

        $this->middleware('auth:'.$this->guard);
        $this->middleware(['tenantPermission:tenant-roles.show'])->only(['index', 'listDropdown', 'getAllWithoutPagination', 'show']);
    }

    public function index(): JsonResponse
    {
        try {
            $perPage = (int) request()->get('per_page', config('app.pagination.per_page'));
            // REQ-028-002: scope the list to the acting tenant (the merged
            // tenant_id is now consumed by TenantRoleFilter::tenantId()).
            $filters = array_merge(request()->only(['search']), ['tenantId' => $this->tenantId]);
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
            $filters = array_merge(request()->only(['search']), ['tenantId' => $this->tenantId]);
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
            $filters = array_merge(request()->only(['search']), ['tenantId' => $this->tenantId]);
            $with = [];
            $selected = [];
            $withCount = ['tenantAdmins'];
            $data = $this->tenantRoleService->getAllWithoutPagination($filters, $with, $selected, withCount: $withCount);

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
                $query->where('tenant_id', auth()->guard($this->guard)->user()->tenant_id);
            }]);

            // REQ-028-002: a role belonging to another tenant returns 404
            // (never 403) — cross-tenant existence cannot be enumerated.
            if ((int) $data->tenant_id !== (int) $this->tenantId) {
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
}
