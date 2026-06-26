<?php

declare(strict_types=1);

namespace Modules\Tenant\App\Http\Controllers\Admin;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Modules\BaseModule\App\Http\Controllers\BaseController;
use Modules\Tenant\App\Contracts\TenantServiceInterface;
use Modules\Tenant\App\Http\Requests\Admin\Tenant\ImportTenantsRequest;
use Modules\Tenant\App\Http\Requests\Admin\Tenant\StoreTenantRequest;
use Modules\Tenant\App\Http\Requests\Admin\Tenant\UpdateTenantRequest;
use Modules\TenantAdmin\App\Http\Requests\Admin\TenantAdmin\UpdateTenantOwnerRequest;
use Modules\Tenant\App\Http\Requests\Admin\WorkingHours\UpdateWorkingHoursRequest;
use Modules\Tenant\App\resources\Admin\Tenant\BaseTenant\BaseTenantCollection;
use Modules\Tenant\App\resources\Admin\Tenant\BaseTenant\BaseTenantDropdownCollection;
use Modules\Tenant\App\resources\Admin\Tenant\BaseTenant\BaseTenantDropdownResource;
use Modules\Tenant\App\resources\Admin\Tenant\TenantResource;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class TenantController extends BaseController
{
    protected $guard;

    protected $_config;

    /**
     * Constructor for TenantController
     *
     * @param  TenantServiceInterface  $tenantService  Service for handling tenant operations
     */
    public function __construct(protected TenantServiceInterface $tenantService)
    {
        $this->guard = 'admin-api';
        
        Auth::setDefaultDriver($this->guard);
        $this->_config = request('_config');
        // permissions
        $this->middleware('auth:'.$this->guard);
        $this->middleware(['permission:tenants.show'])->only(['index', 'show']);
        $this->middleware(['permission:tenants.create'])->only(['store', 'importTenants', 'validateImportTenants']);
        $this->middleware(['permission:tenants.update'])->only(['update', 'show', 'updateWorkingHours', 'updateOwners', 'toggleIsActive']);
        $this->middleware(['permission:tenants.destroy'])->only(['destroy']);
        $this->middleware(['permission:tenants.export'])->only(['exportTenants']);
    }

    protected function getService(): TenantServiceInterface
    {
        return $this->tenantService;
    }

    protected function resourceClass(): string
    {
        return TenantResource::class;
    }

    protected function collectionClass(): string
    {
        return BaseTenantCollection::class;
    }

    protected function indexFilters(Request $request): array
    {
        return $request->only(['search', 'type', 'status']);
    }

    protected function indexWith(): array
    {
        return [];
    }

    protected function showWith(): array
    {
        return [];
    }

    protected function indexWithCount(): array
    {
        return ['users'];
    }

    protected function indexSelected(): array
    {
        return ['id', 'code', 'image', 'type', 'status', 'created_at'];
    }

    protected function showWithCount(): array
    {
        return ['users'];
    }

    protected function createdMessage(): string
    {
        return __('tenant::app.admin.tenants.created-successfully');
    }

    protected function updatedMessage(): string
    {
        return __('tenant::app.admin.tenants.updated-successfully');
    }

    protected function deletedMessage(): string
    {
        return __('tenant::app.admin.tenants.deleted-successfully');
    }

    /**
     * Display a listing of tenants
     *
     * @return JsonResponse Returns paginated collection of tenants
     */
    public function index(Request $request): JsonResponse
    {
        return $this->handleIndex($request);
    }

    public function listDropdown()
    {
        try {
            $with = [];
            $withCount = [];
            $selected = ['id', 'code', 'image'];
            $filters = $this->indexFilters(request());
            $data = $this->tenantService->getAll($filters, $with, $selected, withCount: $withCount, perPage: $this->perPage());

            if ($data instanceof LengthAwarePaginator) {
                return $this->successResponse(new BaseTenantDropdownCollection($data));
            }

            return $this->successResponse(BaseTenantDropdownResource::collection($data));
        } catch (\Exception $e) {
            return $this->internalServerErrorResponse($e);
        }
    }

    /**
     * Store a newly created car brand
     *
     * @param  StoreTenantRequest  $request  The validated request data
     * @return JsonResponse Returns success/error message
     */
    public function store(StoreTenantRequest $request): JsonResponse
    {
        return $this->handleStore($request);
    }

    /**
     * Show details of a specific tenant
     *
     * @param  string  $id  The ID of the tenant
     * @return JsonResponse Returns tenant resource
     */
    public function show($id): JsonResponse
    {
        try {
            $data = $this->tenantService->findOneById((int) $id, $this->showWith(), $this->showSelected(), withCount: $this->showWithCount());
            if (! $data) {
                return $this->errorResponse(
                    [],
                    __('basemodule::app.not-found'),
                    404
                );
            }

            return $this->successResponse(new TenantResource($data));
        } catch (\Exception $e) {
            if ($e instanceof ModelNotFoundException) {
                return $this->errorResponse(
                    [$e->getMessage()],
                    __('basemodule::app.not-found'),
                    404
                );
            }

            return $this->internalServerErrorResponse($e);
        }
    }

    /**
     * Update a specific tenant
     *
     * @param  UpdateTenantRequest  $request  The validated request data
     * @param  string  $id  The ID of the tenant to update
     * @return JsonResponse Returns success/error message
     */
    public function update(UpdateTenantRequest $request, $id): JsonResponse
    {
        try {
            $this->tenantService->updateOne($request->validated(), (int) $id);

            return $this->messageResponse(
                __('tenant::app.admin.tenants.updated-successfully'),
                true,
                200
            );
        } catch (\Exception $e) {
            return $this->handleNotFoundException($e);
        }
    }

    /**
     * Soft delete a specific tenant
     *
     * @param  string  $id  The ID of the tenant to delete
     * @return JsonResponse Returns success/error message
     */
    public function destroy($id): JsonResponse
    {
        try {
            $this->tenantService->deleteOne((int) $id);

            return $this->messageResponse(
                __('tenant::app.admin.tenants.deleted-successfully'),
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
     * Update the working hours of a tenant
     *
     * @param  UpdateWorkingHoursRequest  $request  The validated request data
     * @param  string  $id  The ID of the tenant to update
     * @return JsonResponse Returns success/error message
     */
    public function updateWorkingHours(UpdateWorkingHoursRequest $request, $id): JsonResponse
    {
        try {
            $data = $request->validated();
            $updated = $this->tenantService->updateWorkingHours($id, $data);
            if (! $updated) {
                return $this->errorResponse([], __('basemodule::app.not-found'), 404);
            }

            return $this->messageResponse(
                __('tenant::app.admin.tenants.updated-successfully'),
                true,
                200
            );
        } catch (\Exception $e) {
            return $this->internalServerErrorResponse($e);
        }
    }

    public function updateOwners(UpdateTenantOwnerRequest $request, $id): JsonResponse
    {
        try {
            $data = $request->validated();
            $this->tenantService->updateOwners($id, $data);

            return $this->messageResponse(
                __('tenant::app.admin.tenants.updated-successfully'),
                true,
                200
            );
        } catch (\Exception $e) {
            return $this->internalServerErrorResponse($e);
        }
    }

    /**
     * Import tenants from Excel/CSV file.
     */
    public function importTenants(ImportTenantsRequest $request): JsonResponse
    {
        try {
            $result = $this->tenantService->import(
                $request->getFile(),
                $request->getChunkSize(),
                $request->getOverride()
            );

            return $this->handleImportResult($result);
        } catch (\Exception $e) {
            return $this->internalServerErrorResponse($e);
        }
    }

    /**
     * Validate tenant import without persisting (dry-run).
     */
    public function validateImportTenants(ImportTenantsRequest $request): JsonResponse
    {
        try {
            $result = $this->tenantService->validateImport(
                $request->getFile(),
                $request->getChunkSize(),
                $request->getOverride()
            );

            return $this->handleImportResult($result);
        } catch (\Exception $e) {
            return $this->internalServerErrorResponse($e);
        }
    }

    /**
     * Export tenants to Excel file and download directly.
     */
    public function exportTenants(): JsonResponse|BinaryFileResponse
    {
        return $this->handleExport(1000);
    }

    public function toggleIsActive($id): JsonResponse
    {
        try {
            $isActive = $this->tenantService->toggleIsActive($id);
            if (! $isActive) {
                return $this->messageResponse(
                    __('tenant::app.admin.tenants.is-active-updated-failed'),
                    false,
                    400
                );
            }

            return $this->messageResponse(
                __('tenant::app.admin.tenants.is-active-updated-successfully'),
                true,
                200
            );
        } catch (\Exception $e) {
            return $this->internalServerErrorResponse($e);
        }
    }

    private function perPage(): int
    {
        return (int) request()->get('per_page', config('app.pagination.per_page'));
    }
}
