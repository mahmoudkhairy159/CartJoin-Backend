<?php

namespace Modules\Tenant\App\Http\Controllers\Tenant;

use App\Http\Controllers\Controller;
use App\Support\AdminDropdown;
use App\Traits\ApiResponseTrait;
use Exception;
use Illuminate\Support\Facades\Auth;
use Modules\Tenant\App\Repositories\TenantRoleRepository;
use Modules\Tenant\App\resources\Tenant\TenantRole\BaseTenantRole\BaseTenantRoleCollection;
use Modules\Tenant\App\resources\Tenant\TenantRole\BaseTenantRole\BaseTenantRoleDropdownCollection;
use Modules\Tenant\App\resources\Tenant\TenantRole\BaseTenantRole\BaseTenantRoleResource;
use Modules\Tenant\App\resources\Tenant\TenantRole\TenantRoleResource;

class TenantRoleController extends Controller
{
    use ApiResponseTrait;

    protected $roleRepository;

    protected $tenantId;

    protected $_config;

    protected $guard;

    public function __construct(TenantRoleRepository $roleRepository)
    {
        $this->guard = 'tenant-api';
        request()->merge(['token' => 'true']);
        Auth::setDefaultDriver($this->guard);
        $this->_config = request('_config');
        $this->roleRepository = $roleRepository;
        $this->tenantId = Auth::guard('tenant-api')->user()?->tenant_id;
        request()->merge(['tenant_id' => $this->tenantId]);
        // permissions
        $this->middleware('auth:'.$this->guard);
        $this->middleware(['tenantPermission:tenant-roles.show'])->only(['index', 'listDropdown', 'getAllWithoutPagination', 'show']);
    }

    /**
     * Display a listing of the resource.
     */
    public function index()
    {
        try {
            $perPage = request()->get('per_page', config('app.pagination.per_page'));
            $filters = request()->only(['search']);
            $with = [];
            $selected = [];
            $withCount = ['tenantAdmins'];
            $data = $this->roleRepository->getAll($filters, $with, $selected, withCount: $withCount)->paginate($perPage);

            return $this->successResponse(new BaseTenantRoleCollection($data));
        } catch (Exception $e) {
            return $this->errorResponse(
                [$e->getMessage()],
                __('basemodule::app.something-went-wrong'),
                500
            );
        }
    }

    public function listDropdown()
    {
        try {
            $perPage = AdminDropdown::perPageFromRequestDefault(10);
            $filters = request()->only(['search']);
            $with = [];
            $selected = ['id'];
            $withCount = [];
            $data = $this->roleRepository->getAll($filters, $with, $selected, withCount: $withCount)->paginate($perPage);

            return $this->successResponse(new BaseTenantRoleDropdownCollection($data));
        } catch (Exception $e) {
            return $this->errorResponse(
                [$e->getMessage()],
                __('basemodule::app.something-went-wrong'),
                500
            );
        }
    }

    public function getAllWithoutPagination()
    {
        try {
            $filters = request()->only(['search']);
            $with = [];
            $selected = [];
            $withCount = ['tenantAdmins'];
            $data = $this->roleRepository->getAll($filters, $with, $selected, withCount: $withCount)->get();

            return $this->successResponse(BaseTenantRoleResource::collection($data));
        } catch (Exception $e) {
            return $this->errorResponse(
                [],
                __('basemodule::app.something-went-wrong'),
                500
            );
        }
    }

    /**
     * Show the specified resource.
     */
    public function show($id)
    {
        try {
            $data = $this->roleRepository->with(['tenantAdmins' => function ($query) {
                $query->where('tenant_id', auth()->guard($this->guard)->user()->tenant_id);
            }])->find($id);

            return $this->successResponse(new TenantRoleResource($data));
        } catch (Exception $e) {
            return $this->errorResponse(
                [$e->getMessage()],
                __('basemodule::app.something-went-wrong'),
                500
            );
        }
    }
}
