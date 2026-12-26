<?php

declare(strict_types=1);

namespace Modules\TenantAdmin\App\Http\Controllers\Tenant;

use App\Traits\ResolvesTenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use Modules\BaseModule\App\Http\Controllers\BaseController;
use Modules\BaseModule\App\Http\Requests\Tenant\TenantResourceIndexRequest;
use Modules\TenantAdmin\App\Contracts\TenantAdminServiceInterface;
use Modules\TenantAdmin\App\Http\Requests\Admin\TenantAdmin\ImportTenantAdminsRequest;
use Modules\TenantAdmin\App\Http\Requests\Tenant\ExportTenantAdminsRequest;
use Modules\TenantAdmin\App\Http\Requests\Tenant\TenantAdmin\StoreTenantAdminRequest;
use Modules\TenantAdmin\App\Http\Requests\Tenant\TenantAdmin\UpdateTenantAdminRequest;
use Modules\TenantAdmin\App\resources\Tenant\TenantAdmin\TenantAdminCollection;
use Modules\TenantAdmin\App\resources\Tenant\TenantAdmin\TenantAdminResource;
use Symfony\Component\HttpFoundation\StreamedResponse;

class TenantAdminController extends BaseController
{
    use ResolvesTenantContext;

    protected string $guard;

    protected array $_config;

    /**
     * Authenticated tenant admin's tenant_id. Derived from the resolved auth
     * context, never the request body (Constitution Principle I).
     */
    public function __construct(
        protected TenantAdminServiceInterface $tenantAdminService
    ) {
        $this->guard = 'tenant-api';

        Auth::setDefaultDriver($this->guard);
        $this->_config = request('_config') ?? [];

        $this->middleware('auth:'.$this->guard);
        $this->middleware(['tenantPermission:tenant-admins.show'])->only(['index', 'show']);
        $this->middleware(['tenantPermission:tenant-admins.create'])->only(['store']);
        $this->middleware(['tenantPermission:tenant-admins.update'])->only(['update']);
        $this->middleware(['tenantPermission:tenant-admins.destroy'])->only(['destroy', 'deactivateAdmin']);
        $this->middleware(['tenantPermission:tenant-admins.export'])->only(['exportTenantAdmins', 'exportStatus', 'downloadExported']);
        $this->middleware(['tenantPermission:tenant-admins.import'])->only(['importTenantAdmins', 'validateImportTenantAdmins']);
    }

    protected function getService(): TenantAdminServiceInterface
    {
        return $this->tenantAdminService;
    }

    protected function resourceClass(): string
    {
        return TenantAdminResource::class;
    }

    protected function collectionClass(): string
    {
        return TenantAdminCollection::class;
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

    public const INDEX_FILTERS = ['search', 'roleId', 'isActive', 'blocked', 'deletedByUser'];

    protected function indexFilters(Request $request): array
    {
        // Force-scope every list to the authenticated tenant (Principle I).
        // 'status' removed — tenant_admins has is_active/blocked, no status column.
        return array_merge(
            parent::indexFilters($request),
            ['tenantId' => $this->resolvedTenantId()],
        );
    }

    protected function indexWith(): array
    {
        return [
            'role.translations' => $this->currentLocaleTranslations(),
        ];
    }

    protected function indexSelected(): array
    {
        return [
            'id',
            'tenant_id',
            'role_id',
            'name',
            'username',
            'email',
            'phone',
            'birth_date',
            'image',
            'is_active',
            'blocked',
            'is_owner',
            'branch_access_restricted',
            'deleted_by_user_at',
            'last_login_at',
            'created_at',
            'updated_at',
        ];
    }

    protected function showWith(): array
    {
        return [
            'role.translations' => $this->currentLocaleTranslations(),
            'tenant.translations' => $this->currentLocaleTranslations(),
            'profile',
            'address',
            'createdBy',
            'updatedBy',
        ];
    }

    protected function showSelected(): array
    {
        return [];
    }

    protected function showWithCount(): array
    {
        return [];
    }

    /**
     * Constrain nested translation eager-loads to the active locale.
     */
    private function currentLocaleTranslations(): \Closure
    {
        $locale = app()->getLocale();

        return static function ($query) use ($locale): void {
            $query->where('locale', $locale);
        };
    }

    protected function createdMessage(): string
    {
        return __('tenantadmin::app.tenant.tenant_users.created-successfully');
    }

    protected function updatedMessage(): string
    {
        return __('tenantadmin::app.tenant.tenant_users.updated-successfully');
    }

    protected function deletedMessage(): string
    {
        return __('tenantadmin::app.tenant.tenant_users.deleted-successfully');
    }

    /**
     * Verify the record belongs to the authenticated tenant.
     * Throws a message containing "not found" so the base handleNotFoundException()
     * maps it to a 404 (never 403) — cross-tenant existence cannot be enumerated
     * (Constitution Principle I).
     */
    protected function requireTenantOwnership(int $id): void
    {
        $tenantAdmin = $this->tenantAdminService->findOneById($id);

        if ((int) $tenantAdmin->tenant_id !== (int) $this->resolvedTenantId()) {
            throw new \Exception(__('basemodule::app.not-found'));
        }
    }

    public function index(TenantResourceIndexRequest $request): JsonResponse
    {
        return $this->handleIndex($request);
    }

    public function store(StoreTenantAdminRequest $request): JsonResponse
    {
        try {
            $data = $request->validated();
            // tenant_id from auth context, never the body (Principle I).
            $data['tenant_id'] = $this->resolvedTenantId();

            $this->tenantAdminService->createOne($data, Auth::guard($this->guard)->user());

            return $this->messageResponse($this->createdMessage(), true, 201);
        } catch (\Exception $e) {
            return $this->internalServerErrorResponse($e);
        }
    }

    public function show(int $id): JsonResponse
    {
        try {
            $this->requireTenantOwnership($id);

            return $this->handleShow($id);
        } catch (\Exception $e) {
            return $this->handleNotFoundException($e);
        }
    }

    public function update(UpdateTenantAdminRequest $request, int $id): JsonResponse
    {
        try {
            $this->requireTenantOwnership($id);

            return $this->handleUpdate($request, $id);
        } catch (\Exception $e) {
            return $this->handleNotFoundException($e);
        }
    }

    /**
     * REQ-028-007: override the base hook to pass tenantID through so the
     * Service-layer defense-in-depth check (requireTenantOwnership) actually
     * runs, instead of relying solely on the pre-check above.
     */
    protected function handleUpdate(Request $request, int|string $id): JsonResponse
    {
        try {
            $this->tenantAdminService->updateOne($request->validated(), (int) $id, $this->resolvedTenantId());

            return $this->messageResponse($this->updatedMessage(), true, 200);
        } catch (\Exception $e) {
            return $this->handleNotFoundException($e);
        }
    }

    public function destroy(int $id): JsonResponse
    {
        try {
            $this->requireTenantOwnership($id);

            return $this->handleDestroy($id);
        } catch (\Exception $e) {
            return $this->handleNotFoundException($e);
        }
    }

    /**
     * REQ-028-007: override the base hook to pass tenantID through so the
     * Service-layer defense-in-depth check (requireTenantOwnership) actually
     * runs, instead of relying solely on the pre-check above.
     */
    protected function handleDestroy(int|string $id): JsonResponse
    {
        try {
            $this->tenantAdminService->deleteOne((int) $id, $this->resolvedTenantId());

            return $this->messageResponse($this->deletedMessage(), true, 200);
        } catch (\Exception $e) {
            return $this->handleNotFoundException($e);
        }
    }

    public function deactivateAdmin(int $id): JsonResponse
    {
        try {
            $this->requireTenantOwnership($id);
            // REQ-028-007: pass tenantID for defense-in-depth (Service re-checks).
            $this->tenantAdminService->deactivateAdmin($id, $this->resolvedTenantId());

            return $this->messageResponse(
                __('tenantadmin::app.tenant.tenant_users.deactivated-successfully'),
                true,
                200
            );
        } catch (\Exception $e) {
            return $this->handleNotFoundException($e);
        }
    }

    /**
     * Queue a tenant-admins Excel export (PERF-001), force-scoped to the
     * authenticated tenant (Principle I). Returns a job id for polling
     * /tenant-admins/export/{job}/status and downloading
     * /tenant-admins/export/{job}/download once complete.
     */
    public function exportTenantAdmins(ExportTenantAdminsRequest $request): JsonResponse
    {
        try {
            $result = $this->tenantAdminService->export(
                [...$request->validated(), 'tenantId' => $this->resolvedTenantId()],
                1000,
                $this->authId(),
                $this->guard,
            );

            return $this->handleExportJobResult($result);
        } catch (\Exception $e) {
            return $this->internalServerErrorResponse($e);
        }
    }

    public function exportStatus(string $job): JsonResponse
    {
        $result = $this->tenantAdminService->showExportJob(
            $job,
            $this->authId(),
            $this->guard,
            $this->resolvedTenantId(),
        );

        // An unowned or cross-tenant job is indistinguishable from a missing one.
        if (! $result['success']) {
            return $this->errorResponse($result['errors'] ?? [], $result['message'], 404);
        }

        return $this->handleImportResult($result);
    }

    public function downloadExported(string $job): JsonResponse|StreamedResponse
    {
        $result = $this->tenantAdminService->downloadExportJob(
            $job,
            $this->authId(),
            $this->guard,
            $this->resolvedTenantId(),
        );

        if (! $result['success']) {
            return $this->errorResponse($result['errors'] ?? [], $result['message'], 404);
        }

        return Storage::disk($result['disk'])->download($result['path'], $result['file_name']);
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

    public function importTenantAdmins(ImportTenantAdminsRequest $request): JsonResponse
    {
        try {
            $result = $this->tenantAdminService->import(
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

    public function validateImportTenantAdmins(ImportTenantAdminsRequest $request): JsonResponse
    {
        try {
            $result = $this->tenantAdminService->validateImport(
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
}
