<?php

namespace Modules\User\App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Support\AdminDropdown;
use App\Traits\ApiResponseTrait;
use Exception;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\Auth;
use Modules\User\App\Contracts\UserServiceInterface;
use Modules\User\App\Http\Requests\Admin\User\ImportUsersRequest;
use Modules\User\App\Http\Requests\Admin\User\StoreUserRequest;
use Modules\User\App\Http\Requests\Admin\User\UpdateUserRequest;
use Modules\User\App\resources\Admin\User\UserCollection;
use Modules\User\App\resources\Admin\User\UserDropdownCollection;
use Modules\User\App\resources\Admin\User\UserDropdownResource;
use Modules\User\App\resources\Admin\User\UserResource;

class UserController extends Controller
{
    use ApiResponseTrait;

    protected $_config;

    protected $guard;

    public function __construct(
        protected UserServiceInterface $userService,
    ) {

        $this->guard = 'admin-api';
        request()->merge(['token' => 'true']);
        Auth::setDefaultDriver($this->guard);
        $this->_config = request('_config');
        // permissions
        $this->middleware('auth:'.$this->guard);
        $this->middleware(['permission:users.show'])->only(['index', 'indexTenantUsers', 'show']);
        $this->middleware(['permission:users.create'])->only(['store', 'importUsers', 'validateImportUsers']);
        $this->middleware(['permission:users.update'])->only(['update', 'show', 'toggleStatus', 'restoreUserAccount']);
        $this->middleware(['permission:users.destroy'])->only(['destroy']);
        $this->middleware(['permission:users.export'])->only(['exportUsers']);
    }

    public function listDropdown()
    {
        try {
            $with = [];
            $withCount = [];
            $selected = ['id', 'name', 'image'];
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
            $data = $this->userService->getAllUsers($filters, $with, $selected, withCount: $withCount, perPage: AdminDropdown::perPageFromRequestDefault(10));

            if ($data instanceof LengthAwarePaginator) {
                return $this->successResponse(new UserDropdownCollection($data));
            }

            return $this->successResponse(UserDropdownResource::collection($data));
        } catch (Exception $e) {
            return $this->errorResponse(
                [$e->getMessage()],
                __('app.something-went-wrong'),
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
            $data = $this->userService->getAllUsers($filters, $with, $selected, withCount: $withCount, perPage: $perPage);

            return $this->successResponse(new UserCollection($data));
        } catch (Exception $e) {
            return $this->errorResponse(
                [$e->getMessage()],
                __('app.something-went-wrong'),
                500
            );
        }
    }

 

    public function indexTenantUsers($tenantId)
    {
        try {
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
            $data = $this->userService->getAllTenantUsers($tenantId, $filters, $with, $selected, withCount: $withCount, perPage: $perPage);

            return $this->successResponse(new UserCollection($data));
        } catch (Exception $e) {
            return $this->errorResponse(
                [$e->getMessage()],
                __('app.something-went-wrong'),
                500
            );
        }
    }

    public function store(StoreUserRequest $request)
    {
        try {
            $data = $request->validated();
            $created = $this->userService->create($data);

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
                [],
                __('app.something-went-wrong'),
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
            $data = $this->userService->findUser($id, $with, $selected, withCount: $withCount);
            if (! $data) {
                return $this->errorResponse(
                    [],
                    __('app.not-found'),
                    404
                );
            }

            return $this->successResponse(new UserResource($data));
        } catch (Exception $e) {
            return $this->errorResponse(
                [],
                __('app.something-went-wrong'),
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
            $withCount = [
               
            ];
            $selected = [];
            $user = $this->userService->findUser($id, $with, $selected, withCount: $withCount);
            if (! $user) {
                return $this->errorResponse(
                    [],
                    __('app.not-found'),
                    404
                );
            }
            $data = new UserResource($user);

            return $this->successResponse($data);
        } catch (Exception $e) {

            return $this->errorResponse(
                [],
                __('app.something-went-wrong'),
                500
            );
        }
    }

   

   
    public function update(UpdateUserRequest $request, $id)
    {
        try {
            $user = $this->userService->find($id);
            if (! $user) {
                return $this->errorResponse(
                    [],
                    __('app.not-found'),
                    404
                );
            }

            $data = $request->validated();
            $updated = $this->userService->update($data, $id);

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
            if ($e instanceof ModelNotFoundException) {
                return $this->errorResponse(
                    [],
                    __('app.not-found'),
                    404
                );
            }

            return $this->errorResponse(
                [],
                __('app.something-went-wrong'),
                500
            );
        }
    }

    public function toggleStatus($id)
    {
        try {
            $data = $this->userService->toggleUserStatus($id);

            return $this->successResponse(new UserResource($data), 'User Updated Successfully');
        } catch (Exception $e) {
            return $this->errorResponse(
                [],
                __('app.something-went-wrong'),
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
            $user = $this->userService->find($id);
            if (! $user) {
                return $this->errorResponse(
                    [],
                    __('app.not-found'),
                    404
                );
            }
            $deleted = $this->userService->delete($id);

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
            if ($e instanceof ModelNotFoundException) {
                return $this->errorResponse(
                    [],
                    __('app.not-found'),
                    404
                );
            }

            return $this->errorResponse(
                [],
                __('app.something-went-wrong'),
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
            $result = $this->userService->exportUsers(
                request()->all(),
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
                __('app.something-went-wrong'),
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
            $result = $this->userService->importUsers(
                $request->getFile(),
                $request->getChunkSize(),
                null,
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
                __('app.something-went-wrong'),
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
            $result = $this->userService->validateImportUsers(
                $request->getFile(),
                $request->getChunkSize(),
                null,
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
                __('app.something-went-wrong'),
                500
            );
        }
    }

  
  

  

    /**
     * Restore user account
     *
     * @param  int  $id
     * @return \Illuminate\Http\JsonResponse
     */
    public function restoreUserAccount($id)
    {
        try {
            $restored = $this->userService->restoreUserAccount($id);
            if (! $restored) {
                return $this->messageResponse(
                    __('user::app.users.restored-failed'),
                    false,
                    400
                );
            }

            return $this->messageResponse(
                __('user::app.users.restored-successfully'),
                true,
                200
            );
        } catch (Exception $e) {
            if ($e instanceof ModelNotFoundException) {
                return $this->errorResponse(
                    [],
                    __('app.not-found'),
                    404
                );
            }

            return $this->errorResponse(
                [],
                __('app.something-went-wrong'),
                500
            );
        }
    }
}
