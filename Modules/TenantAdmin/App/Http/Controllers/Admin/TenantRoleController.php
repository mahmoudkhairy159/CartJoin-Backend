<?php

namespace Modules\TenantAdmin\App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Traits\ApiResponseTrait;
use Exception;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\Auth;
use Modules\TenantAdmin\App\Http\Requests\Admin\TenantRole\StoreTenantRoleRequest;
use Modules\TenantAdmin\App\Http\Requests\Admin\TenantRole\UpdateTenantRoleRequest;
use Modules\TenantAdmin\App\Models\TenantRole;
use Modules\TenantAdmin\App\Repositories\TenantRoleRepository;
use Modules\TenantAdmin\App\resources\Admin\TenantRole\BaseTenantRole\BaseTenantRoleCollection;
use Modules\TenantAdmin\App\resources\Admin\TenantRole\BaseTenantRole\BaseTenantRoleResource;
use Modules\TenantAdmin\App\resources\Admin\TenantRole\TenantRoleResource;

class TenantRoleController extends Controller
{
    use ApiResponseTrait;

    protected $roleRepository;

    protected $_config;

    protected $guard;

    public function __construct(TenantRoleRepository $roleRepository)
    {
        $this->guard = 'admin-api';
        
        Auth::setDefaultDriver($this->guard);
        $this->_config = request('_config');
        $this->roleRepository = $roleRepository;
        // permissions
        $this->middleware('auth:'.$this->guard);
        $this->middleware(['permission:tenant-roles.show'])->only(['index', 'show']);
        $this->middleware(['permission:tenant-roles.create'])->only(['store']);
        $this->middleware(['permission:tenant-roles.update'])->only(['update']);
        $this->middleware(['permission:tenant-roles.destroy'])->only(['destroy']);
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
     * Store a newly created resource in storage.
     */
    public function store(StoreTenantRoleRequest $request)
    {
        try {
            $data = $request->validated();
            $data['created_by'] = auth()->guard($this->guard)->id();
            if ($data['permission_type'] == TenantRole::PERMISSION_TYPE_ALL) {
                $data['permissions'] = null;
            }
            $created = $this->roleRepository->create($data);

            if ($created) {
                return $this->messageResponse(
                    __('tenantadmin::app.admin.tenant-roles.created-successfully'),
                    true,
                    201
                );
            }

            return $this->messageResponse(
                __('tenantadmin::app.admin.tenant-roles.created-failed'),
                false,
                400
            );

        } catch (Exception $e) {
            return $this->errorResponse(
                [$e->getMessage()],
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
            $data = $this->roleRepository->with(['translation', 'tenantAdmins'])->find($id);

            return $this->successResponse(new TenantRoleResource($data));
        } catch (Exception $e) {
            return $this->errorResponse(
                [$e->getMessage()],
                __('basemodule::app.something-went-wrong'),
                500
            );
        }
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(UpdateTenantRoleRequest $request, $id)
    {
        try {
            $role = $this->roleRepository->find($id);
            if (! $role) {
                return abort(404);
            }

            $data = $request->validated();
            if ($data['permission_type'] == TenantRole::PERMISSION_TYPE_ALL) {
                $data['permissions'] = null;
            }
            $data['updated_by'] = auth()->guard($this->guard)->id();
            $updated = $this->roleRepository->update($data, $id);

            if ($updated) {
                return $this->messageResponse(
                    __('tenantadmin::app.admin.tenant-roles.updated-successfully'),
                    true,
                    200
                );
            }

            return $this->messageResponse(
                __('tenantadmin::app.admin.tenant-roles.updated-failed'),
                false,
                400
            );

        } catch (Exception $e) {
            if ($e instanceof ModelNotFoundException) {
                return $this->errorResponse(
                    [],
                    __('basemodule::app.not-found'),
                    404
                );
            }

            return $this->errorResponse(
                [$e->getMessage()],
                __('basemodule::app.something-went-wrong'),
                500
            );
        }
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy($id)
    {
        try {
            $role = $this->roleRepository->find($id);
            if (! $role) {
                return abort(404);
            }
            $deleted = $this->roleRepository->delete($id);

            if ($deleted) {
                return $this->messageResponse(
                    __('tenantadmin::app.admin.tenant-roles.deleted-successfully'),
                    true,
                    200
                );
            }

            return $this->messageResponse(
                __('tenantadmin::app.admin.tenant-roles.deleted-failed'),
                false,
                400
            );

        } catch (Exception $e) {
            if ($e instanceof ModelNotFoundException) {
                return $this->errorResponse(
                    [],
                    __('basemodule::app.not-found'),
                    404
                );
            }

            return $this->errorResponse(
                [$e->getMessage()],
                __('basemodule::app.something-went-wrong'),
                500
            );
        }
    }
}
