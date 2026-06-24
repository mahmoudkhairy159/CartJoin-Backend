<?php

namespace Modules\User\App\Http\Controllers\Tenant;

use App\Http\Controllers\Controller;
use App\Support\AdminDropdown;
use App\Traits\ApiResponseTrait;
use Exception;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Auth;
use Modules\User\App\Contracts\UserServiceInterface;
use Modules\User\App\Http\Requests\Tenant\User\ImportUsersRequest;
use Modules\User\App\Http\Requests\Tenant\User\StoreUserRequest;
use Modules\User\App\Http\Requests\Tenant\User\UpdateUserRequest;
use Modules\User\App\resources\Tenant\User\UserCollection;
use Modules\User\App\resources\Tenant\User\UserDropdownCollection;
use Modules\User\App\resources\Tenant\User\UserDropdownResource;
use Modules\User\App\resources\Tenant\User\UserResource;

class UserController extends Controller
{
    use ApiResponseTrait;

    protected $userService;

    protected $_config;

    protected $guard;

    public function __construct(UserServiceInterface $userService)
    {
        $this->guard = 'tenant-api';
        request()->merge(['token' => 'true']);
        Auth::setDefaultDriver($this->guard);
        $this->_config = request('_config');
        $this->userService = $userService;

        // Apply auth middleware per route
        $this->middleware('auth:' . $this->guard);

        $this->middleware(['tenantPermission:users.show'])->only(['index', 'indexTenantUsers', 'show']);
        $this->middleware(['tenantPermission:users.create'])->only(['store', 'importUsers', 'validateImportUsers']);
        $this->middleware(['tenantPermission:users.update'])->only(['update', 'toggleIsActive']);
        $this->middleware(['tenantPermission:users.destroy'])->only(['destroy']);
        $this->middleware(['tenantPermission:users.export'])->only(['exportUsers']);
    }

    public function listDropdown()
    {
        try {
            $tenantId = (int) auth($this->guard)->user()->tenant_id;
            $with = [];
            $withCount = [];
            $selected = ['id', 'name', 'image'];
            $filters = request()->only([
                'search',
                'status',
                'blocked',
                'verified',
                'createdBetween',
                'createdBy',
                'updatedBy',
                'deletedBy',
                'type',
                'address',
            ]);
            $filters['tenantId'] = $tenantId;

            $data = $this->userService->getAll(
                $filters,
                $with,
                $selected,
                withCount: $withCount,
                perPage: AdminDropdown::perPageFromRequestDefault(10)
            );

            if ($data instanceof LengthAwarePaginator) {
                return $this->successResponse(new UserDropdownCollection($data));
            }

            return $this->successResponse(UserDropdownResource::collection($data));
        } catch (Exception $e) {
            return $this->errorResponse(
                [$e->getMessage()],
                __('basemodule::app.something-went-wrong'),
                500
            );
        }
    }

    /**Introduction
    Issues
    Changelog
    FAQ

     * Display a listing of the resource.
     */
    public function index()
    {
        try {
            $tenantId = auth($this->guard)->user()->tenant_id;
            $with = [
                'tenant',

            ];
            $withCount = [];
            $selected = [];
            $filters = request()->all();
            $perPage = request()->get('per_page', 10);
            $data = $this->userService->getAllTenantUsers($tenantId, $filters, $with, $selected, withCount: $withCount, perPage: $perPage);

            return $this->successResponse(new UserCollection($data));
        } catch (Exception $e) {
            return $this->errorResponse(
                [$e->getMessage()],
                __('basemodule::app.something-went-wrong'),
                500
            );
        }
    }

    public function indexTenantUsers($tenantId)
    {
        try {
            $authTenantId = auth($this->guard)->user()->tenant_id;
            if ((int) $tenantId !== (int) $authTenantId) {
                return $this->errorResponse(
                    [],
                    __('basemodule::app.unauthorized'),
                    403
                );
            }

            $with = [
                'tenant',

            ];
            $withCount = [];
            $selected = [];
            $filters = request()->only([
                'search',
                'status',
                'blocked',
                'tenantId',
                'verified',
                'createdBetween',
                'createdBy',
                'updatedBy',
                'deletedBy',
                'type',
                'address',
            ]);
            $perPage = request()->get('per_page', 10);
            $data = $this->userService->getAllTenantUsers((int) $tenantId, $filters, $with, $selected, withCount: $withCount, perPage: $perPage);

            return $this->successResponse(new UserCollection($data));
        } catch (Exception $e) {
            return $this->errorResponse(
                [$e->getMessage()],
                __('basemodule::app.something-went-wrong'),
                500
            );
        }
    }

    public function store(StoreUserRequest $request)
    {
        try {
            $data = $request->validated();
            $data['tenant_id'] = auth($this->guard)->user()->tenant_id;
            $created = $this->userService->createOne($data);

            if ($created) {
                return $this->messageResponse(
                    __('user::app.users.created-successfully'),
                    true,
                    201
                );
            }

            return $this->messageResponse(
                __('user::app.users.created-failed'),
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
            $with = [
                'tenant',

            ];
            $withCount = [];
            $selected = [];
            $tenantId = auth($this->guard)->user()->tenant_id;
            $data = $this->userService->findOneById($id, $with, $selected, withCount: $withCount);
            if (! $data) {
                return $this->errorResponse(
                    [],
                    __('basemodule::app.not-found'),
                    404
                );
            }

            if ($data->tenant_id !== $tenantId) {
                return $this->errorResponse(
                    [],
                    __('basemodule::app.unauthorized'),
                    403
                );
            }

            return $this->successResponse(new UserResource($data));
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
    public function showProfile($id)
    {
        try {
            $with = [
                'tenant',
            ];
            $withCount = [];
            $selected = [];
            $user = $this->userService->findOneById($id, $with, $selected, $withCount);
            if (! $user) {
                return $this->errorResponse(
                    [],
                    __('basemodule::app.not-found'),
                    404
                );
            }
            $data = new UserResource($user);

            return $this->successResponse($data);
        } catch (Exception $e) {

            return $this->errorResponse(
                [$e->getMessage()],
                __('basemodule::app.something-went-wrong'),
                500
            );
        }
    }

    /**
     * Update the specified resource.
     */
    public function update(UpdateUserRequest $request, $id)
    {
        try {
            $tenantId = auth($this->guard)->user()->tenant_id;
            $user = $this->userService->findOneById($id);

            if (! $user) {
                return $this->errorResponse(
                    [],
                    __('basemodule::app.not-found'),
                    404
                );
            }

            // Check if user belongs to the tenant
            if ($user->tenant_id !== $tenantId) {
                return $this->errorResponse(
                    [],
                    __('basemodule::app.unauthorized'),
                    403
                );
            }

            $data = $request->validated();

            $updated = $this->userService->updateOne($data, $id);

            if ($updated) {
                return $this->messageResponse(
                    __('user::app.users.updated-successfully'),
                    true,
                    200
                );
            }

            return $this->messageResponse(
                __('user::app.users.updated-failed'),
                false,
                400
            );
        } catch (Exception $e) {

            return $this->errorResponse(
                [],
                __('basemodule::app.something-went-wrong'),
                500
            );
        }
    }

    /**
     * Toggle user status.
     */
    public function toggleIsActive($id)
    {
        try {
            $tenantId = auth($this->guard)->user()->tenant_id;
            $user = $this->userService->findOneById($id);

            if (! $user) {
                return $this->errorResponse(
                    [],
                    __('basemodule::app.not-found'),
                    404
                );
            }

            // Check if user belongs to the tenant
            if ($user->tenant_id !== $tenantId) {
                return $this->errorResponse(
                    [],
                    __('basemodule::app.unauthorized'),
                    403
                );
            }

            $isActive = $this->userService->toggleIsActive($id);

            if (! $isActive) {
                return $this->messageResponse(
                    __('user::app.users.is-active-updated-failed'),
                    false,
                    400
                );
            }

            return $this->messageResponse(
                __('user::app.users.is-active-updated-successfully'),
                true,
                200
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
     * Remove the specified resource from storage.
     */
    public function destroy($id)
    {
        try {
            $tenantId = auth($this->guard)->user()->tenant_id;
            $user = $this->userService->findOneById($id);

            if (! $user) {
                return $this->errorResponse(
                    [],
                    __('basemodule::app.not-found'),
                    404
                );
            }

            // Check if user belongs to the tenant
            if ($user->tenant_id !== $tenantId) {
                return $this->errorResponse(
                    [],
                    __('basemodule::app.unauthorized'),
                    403
                );
            }

            $deleted = $this->userService->deleteOne($id);

            if (! $deleted) {
                return $this->messageResponse(
                    __('user::app.users.deleted-failed'),
                    false,
                    400
                );
            }

            return $this->messageResponse(
                __('user::app.users.deleted-successfully'),
                true,
                200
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
     * Export users to Excel file and download directly.
     */
    public function exportUsers()
    {
        try {
            $tenantId = auth($this->guard)->user()->tenant_id;
            $filters = request()->all();

            // Force filter by tenant_id
            $filters['tenantId'] = $tenantId;

            $result = $this->userService->export(
                $filters,
                1000
            );

            // If result is an array, it means there was an error
            if (is_array($result)) {
                if (! $result['success']) {
                    return $this->errorResponse(
                        $result['errors'] ?? [],
                        $result['message'],
                        400
                    );
                }

                return $this->successResponse(
                    $result['data'],
                    $result['message']
                );
            }

            // If result is not an array, it's the file download response
            return $result;
        } catch (Exception $e) {
            return $this->errorResponse(
                [$e->getMessage()],
                __('basemodule::app.something-went-wrong'),
                500
            );
        }
    }

    /**
     * Import users from Excel file.
     */
    public function importUsers(ImportUsersRequest $request)
    {
        try {
            $tenantId = auth($this->guard)->user()->tenant_id;

            // Pass tenant_id to the import service
            $result = $this->userService->import(
                $request->getFile(),
                $request->getChunkSize(),
                $tenantId,
                $request->getOverride()
            );

            if (! $result['success']) {
                return $this->errorResponse(
                    $result['errors'] ?? [],
                    $result['message'],
                    400
                );
            }

            return $this->successResponse(
                $result['data'],
                $result['message']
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
     * Validate user import without persisting (dry-run).
     */
    public function validateImportUsers(ImportUsersRequest $request)
    {
        try {
            $tenantId = auth($this->guard)->user()->tenant_id;

            $result = $this->userService->validateImport(
                $request->getFile(),
                $request->getChunkSize(),
                $tenantId,
                $request->getOverride()
            );

            if (! $result['success']) {
                return $this->errorResponse(
                    $result['errors'] ?? [],
                    $result['message'],
                    400
                );
            }

            return $this->successResponse(
                $result['data'],
                $result['message']
            );
        } catch (Exception $e) {
            return $this->errorResponse(
                [$e->getMessage()],
                __('basemodule::app.something-went-wrong'),
                500
            );
        }
    }
}
