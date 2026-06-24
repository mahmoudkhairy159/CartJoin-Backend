<?php

declare(strict_types=1);

namespace Modules\User\App\Http\Controllers\Admin;

use App\Support\AdminDropdown;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Modules\BaseModule\App\Http\Controllers\BaseController;
use Modules\User\App\Contracts\UserServiceInterface;
use Modules\User\App\Http\Requests\Admin\User\ImportUsersRequest;
use Modules\User\App\Http\Requests\Admin\User\StoreUserRequest;
use Modules\User\App\Http\Requests\Admin\User\UpdateUserRequest;
use Modules\User\App\resources\Admin\User\UserCollection;
use Modules\User\App\resources\Admin\User\UserDropdownCollection;
use Modules\User\App\resources\Admin\User\UserDropdownResource;
use Modules\User\App\resources\Admin\User\UserResource;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class UserController extends BaseController
{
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
        $this->middleware(['permission:users.update'])->only(['update', 'show', 'toggleIsActive', 'restoreUserAccount']);
        $this->middleware(['permission:users.destroy'])->only(['destroy']);
        $this->middleware(['permission:users.export'])->only(['exportUsers']);
    }

    protected function getService(): UserServiceInterface
    {
        return $this->userService;
    }

    protected function resourceClass(): string
    {
        return UserResource::class;
    }

    protected function collectionClass(): string
    {
        return UserCollection::class;
    }

    protected function indexFilters(Request $request): array
    {
        return $request->only([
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
    }

    protected function indexWith(): array
    {
        return ['tenant'];
    }

    protected function showWith(): array
    {
        return ['tenant'];
    }

    protected function createdMessage(): string
    {
        return __('user::app.users.created-successfully');
    }

    protected function updatedMessage(): string
    {
        return __('user::app.users.updated-successfully');
    }

    protected function deletedMessage(): string
    {
        return __('user::app.users.deleted-successfully');
    }

    public function listDropdown()
    {
        try {
            $with = [];
            $withCount = [];
            $selected = ['id', 'name', 'image'];
            $filters = $this->indexFilters(request());
            $data = $this->userService->getAll($filters, $with, $selected, withCount: $withCount, perPage: AdminDropdown::perPageFromRequestDefault(10));

            if ($data instanceof LengthAwarePaginator) {
                return $this->successResponse(new UserDropdownCollection($data));
            }

            return $this->successResponse(UserDropdownResource::collection($data));
        } catch (\Exception $e) {
            return $this->internalServerErrorResponse($e);
        }
    }

    /**
     * Display a listing of the resource.
     */
    public function index(Request $request): JsonResponse
    {
        return $this->handleIndex($request);
    }

    public function indexTenantUsers($tenantId)
    {
        try {
            $with = [
                'tenant',

            ];
            $withCount = [];
            $selected = [];
            $filters = $this->indexFilters(request());
            $perPage = request()->get('per_page', 10);
            $data = $this->userService->getAllTenantUsers($tenantId, $filters, $with, $selected, withCount: $withCount, perPage: $perPage);

            return $this->successResponse(new UserCollection($data));
        } catch (\Exception $e) {
            return $this->internalServerErrorResponse($e);
        }
    }

    public function store(StoreUserRequest $request): JsonResponse
    {
        return $this->handleStore($request);
    }

    /**
     * Show the specified resource.
     */
    public function show($id): JsonResponse
    {
        try {
            $data = $this->userService->findOneById($id, $this->showWith(), [], withCount: []);
            if (! $data) {
                return $this->errorResponse(
                    [],
                    __('basemodule::app.not-found'),
                    404
                );
            }

            return $this->successResponse(new UserResource($data));
        } catch (\Exception $e) {
            return $this->handleNotFoundException($e);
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
            $user = $this->userService->findOneById($id, $with, $selected, withCount: $withCount);
            if (! $user) {
                return $this->errorResponse(
                    [],
                    __('basemodule::app.not-found'),
                    404
                );
            }
            $data = new UserResource($user);

            return $this->successResponse($data);
        } catch (\Exception $e) {

            return $this->internalServerErrorResponse($e);
        }
    }

    public function update(UpdateUserRequest $request, $id): JsonResponse
    {
        try {
            $this->userService->findOneById($id);

            $this->userService->updateOne($request->validated(), $id);

            return $this->messageResponse(
                __('user::app.users.updated-successfully'),
                true,
                200
            );
        } catch (\Exception $e) {
            if ($e instanceof ModelNotFoundException) {
                return $this->errorResponse(
                    [],
                    __('basemodule::app.not-found'),
                    404
                );
            }

            return $this->internalServerErrorResponse($e);
        }
    }

    public function toggleIsActive($id)
    {
        try {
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
        } catch (\Exception $e) {
            return $this->internalServerErrorResponse($e);
        }
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy($id): JsonResponse
    {
        try {
            $this->userService->findOneById($id);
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
        } catch (\Exception $e) {
            if ($e instanceof ModelNotFoundException) {
                return $this->errorResponse(
                    [],
                    __('basemodule::app.not-found'),
                    404
                );
            }

            return $this->internalServerErrorResponse($e);
        }
    }

    /**
     * Export users to Excel file and download directly.
     */
    public function exportUsers(): JsonResponse|BinaryFileResponse
    {
        return $this->handleExport(1000);
    }

    /**
     * Import users from Excel file.
     */
    public function importUsers(ImportUsersRequest $request): JsonResponse
    {
        try {
            $result = $this->userService->import(
                $request->getFile(),
                $request->getChunkSize(),
                null,
                $request->getOverride()
            );

            return $this->handleImportResult($result);
        } catch (\Exception $e) {
            return $this->internalServerErrorResponse($e);
        }
    }

    /**
     * Validate user import without persisting (dry-run).
     */
    public function validateImportUsers(ImportUsersRequest $request): JsonResponse
    {
        try {
            $result = $this->userService->validateImport(
                $request->getFile(),
                $request->getChunkSize(),
                null,
                $request->getOverride()
            );

            return $this->handleImportResult($result);
        } catch (\Exception $e) {
            return $this->internalServerErrorResponse($e);
        }
    }

    /**
     * Restore user account
     *
     * @param  int  $id
     */
    public function restoreUserAccount($id): JsonResponse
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
        } catch (\Exception $e) {
            if ($e instanceof ModelNotFoundException) {
                return $this->errorResponse(
                    [],
                    __('basemodule::app.not-found'),
                    404
                );
            }

            return $this->internalServerErrorResponse($e);
        }
    }
}
