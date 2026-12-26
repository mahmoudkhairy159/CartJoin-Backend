<?php

declare(strict_types=1);

namespace Modules\Tenant\App\Http\Controllers\Admin;

use App\Support\AdminDropdown;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Modules\BaseModule\App\Http\Controllers\BaseController;
use Modules\Tenant\App\Contracts\TenantBranchServiceInterface;
use Modules\Tenant\App\Exceptions\BranchLifecycleConflict;
use Modules\Tenant\App\Http\Controllers\Concerns\HandlesTenantBranchLifecycle;
use Modules\Tenant\App\Http\Requests\Admin\ExportTenantBranchesRequest;
use Modules\Tenant\App\Http\Requests\Admin\TenantBranch\ImportTenantBranchesRequest;
use Modules\Tenant\App\Http\Requests\Admin\TenantBranch\StoreTenantBranchRequest;
use Modules\Tenant\App\Http\Requests\Admin\TenantBranch\UpdateTenantBranchRequest;
use Modules\Tenant\App\resources\Admin\TenantBranch\BaseTenantBranchDropdownCollection;
use Modules\Tenant\App\resources\Admin\TenantBranch\BaseTenantBranchDropdownResource;
use Modules\Tenant\App\resources\Admin\TenantBranch\TenantBranchCollection;
use Modules\Tenant\App\resources\Admin\TenantBranch\TenantBranchResource;
use Symfony\Component\HttpFoundation\StreamedResponse;

class TenantBranchController extends BaseController
{
    use HandlesTenantBranchLifecycle;
    protected $_config;

    protected $guard;

    public function __construct(
        protected TenantBranchServiceInterface $branchService,
    ) {

        $this->guard = 'admin-api';

        Auth::setDefaultDriver($this->guard);
        $this->_config = request('_config');
        // permissions — REQ-027-006: branch endpoints use their own
        // tenant-branches.* keys, distinct from tenants.* so branch management
        // can be granted independently of tenant management.
        $this->middleware('auth:'.$this->guard);
        $this->middleware(['permission:tenant-branches.show'])->only(['index', 'getByTenantId', 'show', 'listDropdown', 'removalPreview']);
        $this->middleware(['permission:tenant-branches.create'])->only(['store']);
        $this->middleware(['permission:tenant-branches.update'])->only(['update', 'transition']);
        $this->middleware(['permission:tenant-branches.destroy'])->only(['destroy']);
        $this->middleware(['permission:tenant-branches.export'])->only(['export', 'exportStatus', 'downloadExported']);
        $this->middleware(['permission:tenant-branches.import'])->only(['importTenantBranches', 'validateImportTenantBranches', 'importPreviewStatus']);
    }

    protected function getService(): TenantBranchServiceInterface
    {
        return $this->branchService;
    }

    protected function resourceClass(): string
    {
        return TenantBranchResource::class;
    }

    protected function collectionClass(): string
    {
        return TenantBranchCollection::class;
    }

    protected function indexWith(): array
    {
        return [
            'tenant.translations',
            'address',
            'address.translations',
            'address.city.translations',
            'address.state.translations',
            'address.country.translations',
            'createdBy',
            'updatedBy',
            'translations',
        ];
    }

    protected function indexWithCount(): array
    {
        // Never withCount MorphTo (createdBy/updatedBy): unconstrained morphTo
        // uses the parent model, Laravel aliases it as laravel_reserved_N and
        // mutates the shared model table — breaking orderBy created_at/id.
        return [];
    }

    protected function indexSelected(): array
    {
        return [
            'id',
            'tenant_id',
            'status',
            'default_for_tenant_id',
            'is_pickup_point',
            'working_hours',
            'phone',
            'email',
            'created_by_id',
            'created_by_type',
            'updated_by_id',
            'updated_by_type',
            'created_at',
            'updated_at',
        ];
    }

    protected function showWith(): array
    {
        return [
            'tenant.translations',
            'address',
            'address.translations',
            'address.city.translations',
            'address.state.translations',
            'address.country.translations',
            'createdBy',
            'updatedBy',
            'translations',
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

    protected function indexFilters(Request $request): array
    {
        return $request->only([
            'search',
            'tenantId',
            'tenant_id',
            'createdBetween',
            'createdBy',
            'updatedBy',
        ]);
    }

    protected function createdMessage(): string
    {
        return __('tenant::app.admin.tenant_branches.created-successfully');
    }

    protected function updatedMessage(): string
    {
        return __('tenant::app.admin.tenant_branches.updated-successfully');
    }

    protected function deletedMessage(): string
    {
        return __('tenant::app.admin.tenant_branches.deleted-successfully');
    }

    public function listDropdown()
    {
        try {
            $with = $this->indexWith();
            $withCount = $this->indexWithCount();
            $selected = $this->indexSelected();
            $filters = $this->indexFilters(request());
            $data = $this->branchService->getAll($filters, $with, $selected, withCount: $withCount, perPage: AdminDropdown::perPageFromRequestDefault(10));

            if ($data instanceof LengthAwarePaginator) {
                return $this->successResponse(new BaseTenantBranchDropdownCollection($data));
            }

            return $this->successResponse(BaseTenantBranchDropdownResource::collection($data));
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

    /**
     * Display branches scoped to a single tenant.
     */
    public function getByTenantId(Request $request, int|string $tenantId): JsonResponse
    {
        try {
            $with = $this->indexWith();
            $withCount = $this->indexWithCount();
            $selected = $this->indexSelected();
            $filters = $this->indexFilters($request);
            $perPage = $request->get('per_page', 10);
            $data = $this->branchService->getByTenantId((int) $tenantId, $filters, $with, $selected, withCount: $withCount, perPage: $perPage);

            return $this->successResponse(new TenantBranchCollection($data));
        } catch (\Exception $e) {
            return $this->internalServerErrorResponse($e);
        }
    }

    public function store(StoreTenantBranchRequest $request): JsonResponse
    {
        try {
            $this->branchService->createOne($request->validated());

            return $this->messageResponse($this->createdMessage(), true, 201);
        } catch (ValidationException $exception) {
            return $this->errorResponse($exception->errors(), $exception->getMessage(), 422);
        }
    }

    /**
     * Show the specified resource.
     */
    public function show(int|string $id): JsonResponse
    {
        try {
            $data = $this->branchService->findOneById((int) $id, $this->showWith(), $this->showSelected(), withCount: $this->showWithCount());
            if (! $data) {
                return $this->errorResponse(
                    [],
                    __('basemodule::app.not-found'),
                    404
                );
            }

            return $this->successResponse(new TenantBranchResource($data));
        } catch (\Exception $e) {
            return $this->handleNotFoundException($e);
        }
    }

    public function update(UpdateTenantBranchRequest $request, int|string $id): JsonResponse
    {
        try {

            $this->branchService->updateOne($request->validated(), (int) $id);

            return $this->messageResponse(
                __('tenant::app.admin.tenant_branches.updated-successfully'),
                true,
                200
            );
        } catch (ValidationException $exception) {
            return $this->errorResponse($exception->errors(), $exception->getMessage(), 422);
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
     * Remove the specified resource from storage.
     */
    public function destroy(int|string $id): JsonResponse
    {
        try {
            $deleted = $this->branchService->remove((int) $id, null, Auth::guard($this->guard)->user());

            if (! $deleted) {
                return $this->messageResponse(
                    __('tenant::app.admin.tenant_branches.deleted-failed'),
                    false,
                    400
                );
            }

            return $this->messageResponse(
                __('tenant::app.admin.tenant_branches.deleted-successfully'),
                true,
                200
            );
        } catch (BranchLifecycleConflict $e) {
            return $this->errorResponse($e->blockers, $e->getMessage(), 409);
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

    protected function lifecycleTenantId(): ?int
    {
        return null;
    }

    /**
     * Queue a tenant branches Excel export (PERF-001). Returns a job id for
     * polling /tenant-branches/export/{job}/status and downloading
     * /tenant-branches/export/{job}/download once complete — the workbook is
     * never generated inside this request.
     */
    public function export(ExportTenantBranchesRequest $request): JsonResponse
    {
        try {
            $result = $this->branchService->export(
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
            $this->branchService->showExportJob($job, $this->authId())
        );
    }

    public function downloadExported(string $job): JsonResponse|StreamedResponse
    {
        $result = $this->branchService->downloadExportJob($job, $this->authId());

        if (! $result['success']) {
            return $this->errorResponse($result['errors'] ?? [], $result['message'], 404);
        }

        $disk = Storage::disk($result['disk']);
        if (! $disk instanceof FilesystemAdapter) {
            return $this->errorResponse([], __('tenant::app.export.failed_to_start'), 500);
        }

        return $disk->download($result['path'], $result['file_name']);
    }

    /**
     * Import tenant branches from Excel file.
     */
    public function importTenantBranches(ImportTenantBranchesRequest $request): JsonResponse
    {
        try {
            $result = $this->branchService->import(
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
     * Queue a tenant branches import dry-run preview (PERF-001). Returns a
     * job id for polling /tenant-branches/import/validate/{job}/status — the
     * workbook is never parsed inside this request.
     */
    public function validateImportTenantBranches(ImportTenantBranchesRequest $request): JsonResponse
    {
        try {
            $result = $this->branchService->validateImport(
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

    public function importPreviewStatus(string $job): JsonResponse
    {
        return $this->handleImportResult(
            $this->branchService->showExportJob($job, $this->authId())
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
