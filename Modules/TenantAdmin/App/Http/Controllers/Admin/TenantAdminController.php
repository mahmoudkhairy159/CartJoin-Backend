<?php

declare(strict_types=1);

namespace Modules\TenantAdmin\App\Http\Controllers\Admin;

use App\Support\AdminDropdown;
use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use Modules\BaseModule\App\Http\Controllers\BaseController;
use Modules\TenantAdmin\App\Contracts\TenantAdminServiceInterface;
use Modules\TenantAdmin\App\Http\Requests\Admin\ExportTenantAdminsRequest;
use Modules\TenantAdmin\App\Http\Requests\Admin\TenantAdmin\ImportTenantAdminsRequest;
use Modules\TenantAdmin\App\Http\Requests\Admin\TenantAdmin\StoreTenantAdminRequest;
use Modules\TenantAdmin\App\Http\Requests\Admin\TenantAdmin\UpdateTenantAdminRequest;
use Modules\TenantAdmin\App\resources\Admin\TenantAdmin\TenantAdminCollection;
use Modules\TenantAdmin\App\resources\Admin\TenantAdmin\TenantAdminDropdownCollection;
use Modules\TenantAdmin\App\resources\Admin\TenantAdmin\TenantAdminResource;
use Symfony\Component\HttpFoundation\StreamedResponse;

class TenantAdminController extends BaseController
{
    protected string $guard;

    protected array $_config;

    public function __construct(
        protected TenantAdminServiceInterface $tenantAdminService
    ) {
        $this->guard = 'admin-api';

        Auth::setDefaultDriver($this->guard);
        $this->_config = request('_config') ?? [];

        $this->middleware('auth:'.$this->guard);
        $this->middleware(['permission:tenant-admins.show'])->only(['index', 'show', 'listDropdown', 'indexTenantAdmins']);
        $this->middleware(['permission:tenant-admins.create'])->only(['store']);
        $this->middleware(['permission:tenant-admins.update'])->only(['update', 'restoreTenantAdminAccount']);
        $this->middleware(['permission:tenant-admins.destroy'])->only(['destroy', 'deactivateAdmin']);
        $this->middleware(['permission:tenant-admins.export'])->only(['exportTenantAdmins', 'exportStatus', 'downloadExported']);
        $this->middleware(['permission:tenant-admins.import'])->only(['importTenantAdmins', 'validateImportTenantAdmins', 'importPreviewStatus']);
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

    protected function indexFilters(Request $request): array
    {
        // 'status' removed — tenant_admins has is_active/blocked, no status column.
        return $request->only(['search', 'tenantId', 'roleId', 'isActive', 'blocked', 'deletedByUser']);
    }

    protected function indexWith(): array
    {
        // TenantRole and Tenant are both Astrotomic translatables, and the list
        // resource reads their translated `name`. Without the nested
        // translations relation each row lazy-loads its own — an N+1 across the
        // whole page.
        return ['role.translations', 'tenant.translations'];
    }

    protected function indexSelected(): array
    {
        // 'status' removed — column does not exist; is_active replaces it.
        return [
            'id',
            'tenant_id',
            'role_id',
            'name',
            'email',
            'image',
            'is_active',
            'blocked',
            'is_owner',
            'branch_access_restricted',
            'deleted_by_user_at',
            'created_at',
            'updated_at',
        ];
    }

    protected function showWith(): array
    {
        // TenantAdminResource declares profile/tenant/createdBy/updatedBy behind
        // whenLoaded(), but only role and address were eager-loaded — so those
        // four keys were silently absent from every show response and the
        // dashboard could not render owning-tenant or audit attribution.
        // Translations are nested because TenantRole and Tenant are both
        // Astrotomic translatables and the resources read their translated name.
        return [
            'role.translations',
            'tenant.translations',
            'profile',
            'address',
            'createdBy',
            'updatedBy',
        ];
    }

    protected function createdMessage(): string
    {
        return __('tenantadmin::app.admin.tenant_admins.created-successfully');
    }

    protected function updatedMessage(): string
    {
        return __('tenantadmin::app.admin.tenant_admins.updated-successfully');
    }

    protected function deletedMessage(): string
    {
        return __('tenantadmin::app.admin.tenant_admins.deleted-successfully');
    }

    protected function notFoundMessage(): string
    {
        return __('basemodule::app.not-found');
    }

    public function index(Request $request): JsonResponse
    {
        return $this->handleIndex($request);
    }

    public function listDropdown(): JsonResponse
    {
        try {
            $filters = request()->only(['search', 'tenantId', 'roleId', 'isActive', 'blocked']);
            $with = [];
            $selected = ['id', 'name', 'image'];
            $withCount = [];
            $data = $this->tenantAdminService->getAll(
                $filters,
                $with,
                $selected,
                perPage: AdminDropdown::perPageFromRequestDefault(10),
                withCount: $withCount
            );

            return $this->successResponse(new TenantAdminDropdownCollection($data));
        } catch (\Exception $e) {
            return $this->internalServerErrorResponse($e);
        }
    }

    public function indexTenantAdmins(int $tenantId): JsonResponse
    {
        try {
            $with = ['role'];
            $withCount = [];
            $selected = $this->indexSelected();
            $filters = $this->indexFilters(request());
            $perPage = (int) request()->get('per_page', config('app.pagination.per_page'));
            $data = $this->tenantAdminService->listTenantAdmins($tenantId, $filters, $with, $selected, withCount: $withCount, perPage: $perPage);

            return $this->successResponse(new TenantAdminCollection($data));
        } catch (\Exception $e) {
            return $this->internalServerErrorResponse($e);
        }
    }

    public function store(StoreTenantAdminRequest $request): JsonResponse
    {
        return $this->handleStore($request);
    }

    public function show(int $id): JsonResponse
    {
        return $this->handleShow($id);
    }

    public function update(UpdateTenantAdminRequest $request, int $id): JsonResponse
    {
        return $this->handleUpdate($request, $id);
    }

    public function destroy(int $id): JsonResponse
    {
        return $this->handleDestroy($id);
    }

    public function deactivateAdmin(int $id): JsonResponse
    {
        try {
            $isActive = $this->tenantAdminService->toggleIsActive($id);

            if ($isActive) {
                return $this->messageResponse(
                    __('tenantadmin::app.admin.tenant_admins.is-active-updated-successfully'),
                    true,
                    200
                );
            }

            return $this->messageResponse(
                __('tenantadmin::app.admin.tenant_admins.deactivated-failed'),
                false,
                400
            );
        } catch (\Exception $e) {
            return $this->handleNotFoundException($e);
        }
    }

    public function restoreTenantAdminAccount(int $id): JsonResponse
    {
        try {
            $this->tenantAdminService->restoreTenantAdminAccount($id);

            return $this->messageResponse(
                __('tenantadmin::app.admin.tenant_admins.restored-successfully'),
                true,
                200
            );
        } catch (\Exception $e) {
            return $this->handleNotFoundException($e);
        }
    }

    public function importTenantAdmins(ImportTenantAdminsRequest $request): JsonResponse
    {
        try {
            $result = $this->tenantAdminService->import(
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

    public function validateImportTenantAdmins(ImportTenantAdminsRequest $request): JsonResponse
    {
        try {
            $result = $this->tenantAdminService->validateImport(
                $request->getFile(),
                $request->getChunkSize(),
                null,
                $request->getOverride(),
                $this->authId(),
            );

            return $this->handleImportResult($result);
        } catch (\Exception $e) {
            return $this->internalServerErrorResponse($e);
        }
    }

    public function exportTenantAdmins(ExportTenantAdminsRequest $request): JsonResponse
    {
        try {
            $result = $this->tenantAdminService->export(
                $request->validated(),
                1000,
                $this->authId(),
            );

            return $this->handleExportJobResult($result);
        } catch (\Exception $e) {
            return $this->internalServerErrorResponse($e);
        }
    }

    public function exportStatus(string $job): JsonResponse
    {
        return $this->handleImportResult(
            $this->tenantAdminService->showExportJob($job, $this->authId())
        );
    }

    public function downloadExported(string $job): JsonResponse|StreamedResponse
    {
        $result = $this->tenantAdminService->downloadExportJob($job, $this->authId());

        if (! $result['success']) {
            return $this->errorResponse($result['errors'] ?? [], $result['message'], 404);
        }

        $disk = Storage::disk($result['disk']);
        if (! $disk instanceof FilesystemAdapter) {
            return $this->errorResponse([], __('tenantadmin::app.export.failed_to_start'), 500);
        }

        return $disk->download($result['path'], $result['file_name']);
    }

    public function importPreviewStatus(string $job): JsonResponse
    {
        return $this->handleImportResult(
            $this->tenantAdminService->showExportJob($job, $this->authId())
        );
    }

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
