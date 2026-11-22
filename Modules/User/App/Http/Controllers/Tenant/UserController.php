<?php

declare(strict_types=1);

namespace Modules\User\App\Http\Controllers\Tenant;

use App\Support\AdminDropdown;
use App\Traits\ResolvesTenantContext;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use Modules\BaseModule\App\Http\Controllers\BaseController;
use Modules\User\App\Contracts\UserServiceInterface;
use Modules\User\App\Http\Requests\Tenant\User\ImportUsersRequest;
use Modules\User\App\Http\Requests\Tenant\User\StoreUserRequest;
use Modules\User\App\Http\Requests\Tenant\User\UpdateUserRequest;
use Modules\User\App\resources\Tenant\User\UserCollection;
use Modules\User\App\resources\Tenant\User\UserDropdownCollection;
use Modules\User\App\resources\Tenant\User\UserDropdownResource;
use Modules\User\App\resources\Tenant\User\UserResource;

class UserController extends BaseController
{
    use ResolvesTenantContext;

    protected string $guard;

    protected array $_config = [];

    /**
     * Authenticated tenant admin's tenant_id. Derived from the resolved auth
     * context, never the request body (Constitution Principle I).
     */
    protected UserServiceInterface $userService;

    public function __construct(UserServiceInterface $userService)
    {
        $this->guard = 'tenant-api';

        Auth::setDefaultDriver($this->guard);
        $this->_config = request('_config') ?? [];
        $this->userService = $userService;

        // Apply auth middleware per route
        $this->middleware('auth:'.$this->guard);

        $this->middleware(['tenantPermission:users.show'])->only(['index', 'indexTenantUsers', 'show']);
        $this->middleware(['tenantPermission:users.create'])->only(['store', 'invite']);
        $this->middleware(['tenantPermission:users.update'])->only(['update', 'toggleIsActive']);
        $this->middleware(['tenantPermission:users.destroy'])->only(['destroy']);
        $this->middleware(['tenantPermission:users.export'])->only(['exportUsers', 'exportUsersStatus', 'downloadExportedUsers']);
        $this->middleware(['tenantPermission:users.import'])->only(['importUsers', 'validateImportUsers', 'importPreviewStatus']);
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

    /**
     * @return list<string>
     */
    protected function indexSortableColumns(): array
    {
        return [
            ...parent::indexSortableColumns(),
            'name',
            'username',
            'email',
            'phone',
            'is_active',
        ];
    }

    protected function indexWith(): array
    {
        return [];
    }

    protected function showWith(): array
    {
        return [];
    }

    /**
     * Force-scope every list to the authenticated tenant (Principle I).
     */
    protected function indexFilters(Request $request): array
    {
        return array_merge(
            $request->only(['search', 'isActive', 'blocked', 'verified', 'createdBetween']),
            ['customerTenantId' => $this->resolvedTenantId()],
        );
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
        return __('user::app.users.store-access-revoked');
    }

    /**
     * Verify the record belongs to the authenticated tenant.
     * Throws a message containing "not found" so the base handleNotFoundException()
     * maps it to a 404 (never 403) — cross-tenant existence cannot be enumerated
     * (Constitution Principle I).
     */
    protected function requireTenantOwnership(int $id): void
    {
        $user = $this->userService->findOneById($id);

        if (! $user->tenantCustomers()->where('tenant_customers.tenant_id', $this->resolvedTenantId())->exists()) {
            throw new \Exception(__('basemodule::app.not-found'));
        }
    }

    public function listDropdown()
    {
        $actor = Auth::guard('tenant-api')->user();
        if (! collect(['users.show', 'user_groups.manage_members', 'order-drafts.manage', 'price_lists.show'])
            ->contains(fn (string $permission) => $actor?->hasPermission($permission))) {
            return $this->errorResponse([], __('basemodule::app.unauthorized'), 403);
        }

        try {
            $tenantId = $this->resolvedTenantId();
            if ($tenantId === null) {
                return $this->errorResponse([], __('basemodule::app.not-found'), 404);
            }

            $selected = ['id', 'name', 'image'];
            $data = $this->userService->getAll(
                [
                    'customerTenantId' => $tenantId,
                    'pickerName' => request()->string('search')->trim()->substr(0, 120)->toString(),
                    'registeredCustomer' => 1,
                ],
                [],
                $selected,
                withCount: [],
                perPage: AdminDropdown::perPageFromRequestDefault(10)
            );

            if ($data instanceof LengthAwarePaginator) {
                return $this->successResponse(new UserDropdownCollection($data));
            }

            return $this->successResponse(UserDropdownResource::collection($data));
        } catch (\Exception $e) {
            return $this->internalServerErrorResponse($e);
        }
    }

    /**
     * Display a listing of the resource (scoped to the authenticated tenant).
     */
    public function index(Request $request): JsonResponse
    {
        return $this->handleIndex($request);
    }

    /**
     * List users for a specific tenant. Tenant admins may only target their
     * own tenant — wrong-tenant requests return 404, never 403 (Principle I).
     */
    public function indexTenantUsers($tenantId): JsonResponse
    {
        try {
            if ((int) $tenantId !== (int) $this->resolvedTenantId()) {
                return $this->errorResponse(
                    [],
                    __('basemodule::app.not-found'),
                    404
                );
            }

            $filters = $this->indexFilters(request());
            $perPage = (int) request()->get('per_page', 10);
            $data = $this->userService->getAllTenantUsers(
                (int) $tenantId,
                $filters,
                $this->indexWith(),
                $this->indexSelected(),
                withCount: $this->indexWithCount(),
                perPage: $perPage
            );

            return $this->successResponse(new UserCollection($data));
        } catch (\Exception $e) {
            return $this->internalServerErrorResponse($e);
        }
    }

    public function store(StoreUserRequest $request): JsonResponse
    {
        try {
            $data = $request->validated();
            // tenant_id from auth context, never the body (Principle I).
            $data['tenant_id'] = $this->resolvedTenantId();
            $created = $this->userService->createOne($data);

            if (! $created) {
                return $this->messageResponse(
                    __('user::app.users.created-failed'),
                    false,
                    400
                );
            }

            return $this->messageResponse($this->createdMessage(), true, 201);
        } catch (\Exception $e) {
            return $this->internalServerErrorResponse($e);
        }
    }

    public function invite(Request $request, int $id): JsonResponse
    {
        $this->userService->inviteUser($id, (string) $request->ip(), app()->getLocale());

        return $this->messageResponse(__('auth::customer.setup_requested'), true, 202)->header('Cache-Control', 'no-store');
    }

    public function show($id): JsonResponse
    {
        try {
            $this->requireTenantOwnership((int) $id);

            return $this->handleShow((int) $id);
        } catch (\Exception $e) {
            return $this->handleNotFoundException($e);
        }
    }

    public function update(UpdateUserRequest $request, $id): JsonResponse
    {
        try {
            $this->requireTenantOwnership((int) $id);

            return $this->handleUpdate($request, (int) $id);
        } catch (\Exception $e) {
            return $this->handleNotFoundException($e);
        }
    }

    public function toggleIsActive($id): JsonResponse
    {
        try {
            $this->requireTenantOwnership((int) $id);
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
            return $this->handleNotFoundException($e);
        }
    }

    public function destroy($id): JsonResponse
    {
        try {
            $this->requireTenantOwnership((int) $id);

            return $this->handleDestroy((int) $id);
        } catch (\Exception $e) {
            return $this->handleNotFoundException($e);
        }
    }

    /**
     * Queue a users Excel export (PERF-001), scoped to the authenticated
     * tenant. Returns a job id for polling /users/export/{job}/status and
     * downloading /users/export/{job}/download once complete.
     */
    public function exportUsers(): JsonResponse
    {
        try {
            $result = $this->userService->export(
                $this->exportFilters(request()),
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
     * Force-scope exports to the authenticated tenant (Principle I).
     */
    protected function exportFilters(Request $request): array
    {
        return array_merge(
            $request->only(['search', 'isActive', 'blocked', 'verified', 'createdBetween']),
            ['customerTenantId' => $this->resolvedTenantId(), 'registeredCustomer' => 1],
        );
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
                $this->resolvedTenantId(),
                $request->getOverride()
            );

            return $this->handleImportResult($result);
        } catch (\Exception $e) {
            return $this->internalServerErrorResponse($e);
        }
    }

    /**
     * Queue an import dry-run preview (PERF-001), scoped to the
     * authenticated tenant. Returns a job id for polling
     * /users/import/validate/{job}/status.
     */
    public function validateImportUsers(ImportUsersRequest $request): JsonResponse
    {
        try {
            $result = $this->userService->validateImport(
                $request->getFile(),
                $request->getChunkSize(),
                $this->resolvedTenantId(),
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
}
