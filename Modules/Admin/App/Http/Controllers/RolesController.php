<?php

declare(strict_types=1);

namespace Modules\Admin\App\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Support\AdminDropdown;
use App\Traits\ApiResponseTrait;
use Exception;
use Illuminate\Support\Facades\Auth;
use Modules\Admin\App\Contracts\RoleServiceInterface;
use Modules\Admin\App\Http\Requests\Role\StoreRoleRequest;
use Modules\Admin\App\Http\Requests\Role\UpdateRoleRequest;
use Modules\Admin\App\resources\Role\BaseRoleResource;
use Modules\Admin\App\resources\Role\RoleCollection;
use Modules\Admin\App\resources\Role\RoleDropdownCollection;
use Modules\Admin\App\resources\Role\RoleResource;

class RolesController extends Controller
{
    use ApiResponseTrait;

    protected string $guard;

    protected array $_config;

    public function __construct(
        protected RoleServiceInterface $roleService
    ) {
        $this->guard = 'admin-api';
        request()->merge(['token' => 'true']);
        Auth::setDefaultDriver($this->guard);
        $this->_config = request('_config') ?? [];

        // permissions
        $this->middleware('auth:'.$this->guard);
        $this->middleware(['permission:roles.show'])->only(['index', 'show']);
        $this->middleware(['permission:roles.create'])->only(['store']);
        $this->middleware(['permission:roles.update'])->only(['update']);
        $this->middleware(['permission:roles.destroy'])->only(['destroy']);
    }

    /**
     * Display a listing of the resource.
     */
    public function index()
    {
        try {
            $filters = request()->all();
            $with = [];
            $selected = [];
            $withCount = ['admins'];
            $perPage = request()->get('per_page', 10);
            $data = $this->roleService->getAllRoles($filters, $with, $selected, withCount: $withCount, perPage: $perPage);

            return $this->successResponse(new RoleCollection($data));
        } catch (Exception $e) {
            return $this->internalServerErrorResponse($e);
        }
    }

    public function listDropdown()
    {
        try {
            $filters = request()->all();
            $with = [];
            $selected = ['id'];
            $withCount = [];
            $data = $this->roleService->getAllRoles($filters, $with, $selected, withCount: $withCount, perPage: AdminDropdown::perPageFromRequestDefault(10));

            return $this->successResponse(new RoleDropdownCollection($data));
        } catch (Exception $e) {
            return $this->internalServerErrorResponse($e);
        }
    }

    public function getAllWithoutPagination()
    {
        try {
            $filters = request()->all();
            $with = [];
            $selected = [];
            $withCount = ['admins'];
            $data = $this->roleService->getAllRolesWithoutPagination($filters, $with, $selected, withCount: $withCount);

            return $this->successResponse(BaseRoleResource::collection($data));
        } catch (Exception $e) {
            return $this->internalServerErrorResponse($e);
        }
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(StoreRoleRequest $request)
    {
        try {
            $data = $request->validated();
            $createdBy = auth()->guard($this->guard)->id();

            $created = $this->roleService->createRole($data, $createdBy);

            if ($created) {
                return $this->messageResponse(
                    __('admin::app.roles.created-successfully'),
                    true,
                    201
                );
            }

            return $this->messageResponse(
                __('admin::app.roles.created-failed'),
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
    public function show(int $id)
    {
        try {
            $with = [];
            $selected = [];
            $withCount = ['admins'];
            $data = $this->roleService->findRole($id, $with, $selected, $withCount);

            return $this->successResponse(new RoleResource($data));
        } catch (Exception $e) {
            return $this->internalServerErrorResponse($e);
        }
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(UpdateRoleRequest $request, int $id)
    {
        try {
            $data = $request->validated();
            $updatedBy = auth()->guard($this->guard)->id();
            // if ($id == 1) {
            //     return $this->messageResponse(
            //         'You cannot update the super admin role.',
            //         false,
            //         400
            //     );
            // }

            $updated = $this->roleService->updateRole($data, $id, $updatedBy);

            if ($updated) {
                return $this->messageResponse(
                    __('admin::app.roles.updated-successfully'),
                    true,
                    200
                );
            }

            return $this->messageResponse(
                __('admin::app.roles.updated-failed'),
                false,
                400
            );
        } catch (Exception $e) {
            return $this->handleRoleActionException($e);
        }
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(int $id)
    {
        try {
            if ($id == 1) {
                return $this->messageResponse(
                    'You cannot delete the super admin role.',
                    false,
                    400
                );
            }
            $deleted = $this->roleService->deleteRole($id);

            if ($deleted) {
                return $this->messageResponse(
                    __('admin::app.roles.deleted-successfully'),
                    true,
                    200
                );
            }

            return $this->messageResponse(
                __('admin::app.roles.deleted-failed'),
                false,
                400
            );
        } catch (Exception $e) {
            return $this->handleRoleActionException($e);
        }
    }

    private function handleRoleActionException(Exception $exception)
    {
        if ($exception->getMessage() === 'Role not found') {
            return abort(404);
        }

        return $this->internalServerErrorResponse($exception);
    }

    private function internalServerErrorResponse(Exception $exception)
    {
        return $this->errorResponse(
            [$exception->getMessage() ?? ''],
            __('basemodule::app.something-went-wrong'),
            500
        );
    }
}
