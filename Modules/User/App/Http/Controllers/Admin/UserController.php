<?php

declare(strict_types=1);

namespace Modules\User\App\Http\Controllers\Admin;

use App\Support\AdminDropdown;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use Modules\BaseModule\App\Http\Controllers\BaseController;
use Modules\User\App\Contracts\UserServiceInterface;
use Modules\User\App\Http\Requests\Admin\ExportUsersRequest;
use Modules\User\App\Http\Requests\Admin\User\ImportUsersRequest;
use Modules\User\App\Http\Requests\Admin\User\StoreUserRequest;
use Modules\User\App\Http\Requests\Admin\User\UpdateUserRequest;
use Modules\User\App\resources\Admin\User\UserCollection;
use Modules\User\App\resources\Admin\User\UserDropdownCollection;
use Modules\User\App\resources\Admin\User\UserDropdownResource;
use Modules\User\App\resources\Admin\User\UserResource;

class UserController extends BaseController
{
    protected $_config;

    protected $guard;

    public function __construct(
        protected UserServiceInterface $userService,
    ) {

        $this->guard = 'admin-api';

        Auth::setDefaultDriver($this->guard);
        $this->_config = request('_config');
        // permissions
        $this->middleware('auth:'.$this->guard);
        $this->middleware(['permission:users.show'])->only(['index', 'indexTenantUsers', 'show']);
        $this->middleware(['permission:users.create'])->only(['store', 'invite']);
        $this->middleware(['permission:users.update'])->only(['update', 'toggleIsActive', 'restoreUserAccount', 'closedAccount']);
        $this->middleware(['permission:users.destroy'])->only(['destroy']);
        $this->middleware(['permission:users.export'])->only(['exportUsers', 'exportUsersStatus', 'downloadExportedUsers']);
        $this->middleware(['permission:users.import'])->only(['importUsers', 'validateImportUsers', 'importPreviewStatus']);
    }

    /**
     * The base whitelist plus `userGroupId`, so a user group's members are a
     * real server-filtered list (UserFilter::userGroupId()).
     */
    protected function indexFilters(Request $request): array
    {
        return array_merge(parent::indexFilters($request), $request->only(['userGroupId', 'customerTenantId']));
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

    protected function createdMessage(): string
    {
        return __('user::app.users.created-successfully');
    }

    protected function updatedMessage(): string
    {
        return __('user::app.users.updated-successfully');
    }

    /**
     * The resource's `created_by`/`updated_by` blocks are `whenLoaded`-guarded,
     * so without this override the admin detail screen has no readable
     * "who touched this account" trail. The morph relations resolve in one
     * query each, on this single-model read only.
     */
    protected function showWith(): array
    {
        return ['tenant', 'createdBy', 'updatedBy'];
    }

    protected function deletedMessage(): string
    {
        return __('user::app.users.deleted-successfully');
    }

    public function listDropdown()
    {
        $actor = Auth::guard('admin-api')->user();
        if (! collect(['users.show', 'orders.show', 'reviews.show', 'notifications.send'])
            ->contains(fn (string $permission) => $actor?->hasPermission($permission))) {
            return $this->errorResponse([], __('basemodule::app.unauthorized'), 403);
        }

        try {
            $with = [];
            $withCount = [];
            $selected = ['id', 'name', 'image'];
            $filters = [
                'pickerName' => request()->string('search')->trim()->substr(0, 120)->toString(),
                'registeredCustomer' => 1,
            ];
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

    public function indexTenantUsers(int|string $tenantId): JsonResponse
    {
        try {
            $with = $this->indexWith();
            $withCount = $this->indexWithCount();
            $selected = $this->indexSelected();
            $filters = $this->indexFilters(request());
            $perPage = request()->get('per_page', 10);
            $data = $this->userService->getAllTenantUsers((int) $tenantId, $filters, $with, $selected, withCount: $withCount, perPage: $perPage);

            return $this->successResponse(new UserCollection($data));
        } catch (\Exception $e) {
            return $this->internalServerErrorResponse($e);
        }
    }

    public function store(StoreUserRequest $request): JsonResponse
    {
        return $this->handleStore($request);
    }

    public function invite(Request $request, int $id): JsonResponse
    {
        $this->userService->inviteUser($id, (string) $request->ip(), app()->getLocale());

        return $this->messageResponse(__('auth::customer.setup_requested'), true, 202)->header('Cache-Control', 'no-store');
    }

    /**
     * Show the specified resource.
     */
    public function show(int|string $id): JsonResponse
    {
        try {
            $data = $this->userService->findOneById((int) $id, $this->showWith(), [], withCount: []);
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
    public function update(UpdateUserRequest $request, int|string $id): JsonResponse
    {
        try {
            $this->userService->findOneById((int) $id);

            $this->userService->updateOne($request->validated(), (int) $id);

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

    public function toggleIsActive(int|string $id)
    {
        try {
            $isActive = $this->userService->toggleIsActive((int) $id);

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
    public function destroy(int|string $id): JsonResponse
    {
        try {
            $this->userService->findOneById((int) $id);
            $deleted = $this->userService->deleteOne((int) $id);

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
     * Queue a users Excel export (PERF-001). Returns a job id for polling
     * /users/export/{job}/status and downloading /users/export/{job}/download
     * once complete — the workbook is never generated inside this request.
     */
    public function exportUsers(ExportUsersRequest $request): JsonResponse
    {
        try {
            $result = $this->userService->export(
                $request->validated(),
                1000,
                $this->guard,
                $this->authId(),
            );

            return $this->handleExportJobResult($result);
        } catch (\Exception $e) {
            return $this->internalServerErrorResponse($e);
        }
    }

    public function exportUsersStatus(string $job): JsonResponse
    {
        return $this->handleImportResult(
            $this->userService->showExportJob($job, $this->guard, $this->authId())
        );
    }

    public function downloadExportedUsers(string $job)
    {
        $result = $this->userService->downloadExportJob($job, $this->guard, $this->authId());

        if (! $result['success']) {
            return $this->errorResponse($result['errors'] ?? [], $result['message'], 404);
        }

        return Storage::disk($result['disk'])->download($result['path'], $result['file_name']);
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
     * Queue an import dry-run preview (PERF-001). Returns a job id for
     * polling /users/import/validate/{job}/status — the workbook is never
     * parsed inside this request.
     */
    public function validateImportUsers(ImportUsersRequest $request): JsonResponse
    {
        try {
            $result = $this->userService->validateImport(
                $request->getFile(),
                $request->getChunkSize(),
                null,
                $request->getOverride(),
                $this->guard,
                $this->authId(),
            );

            return $this->handleImportResult($result);
        } catch (\Exception $e) {
            return $this->internalServerErrorResponse($e);
        }
    }

    public function importPreviewStatus(string $job): JsonResponse
    {
        return $this->handleImportResult(
            $this->userService->showExportJob($job, $this->guard, $this->authId())
        );
    }

    /**
     * Job dispatch responses use 202 Accepted (work is queued, not done).
     */
    protected function handleExportJobResult(array $result): JsonResponse
    {
        if (! $result['success']) {
            return $this->errorResponse($result['errors'] ?? [], $result['message'], 400);
        }

        return $this->successResponse($result['data'] ?? null, $result['message'] ?? '', 202);
    }

    private function authId(): ?int
    {
        $user = Auth::guard($this->guard)->user();

        return $user ? (int) $user->getAuthIdentifier() : null;
    }

    /**
     * Restore user account
     *
     * @param  int  $id
     */
    public function closedAccount(int $id): JsonResponse
    {
        return $this->successResponse($this->userService->closedAccount($id))->header('Cache-Control', 'no-store');
    }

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
