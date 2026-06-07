<?php

namespace Modules\Tenant\App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Traits\ApiResponseTrait;
use Exception;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\Auth;
use Modules\Tenant\App\Contracts\TenantServiceInterface;
use Modules\Tenant\App\Http\Requests\Admin\Tenant\ImportTenantsRequest;
use Modules\Tenant\App\Http\Requests\Admin\Tenant\StoreTenantRequest;
use Modules\Tenant\App\Http\Requests\Admin\Tenant\UpdateTenantRequest;
use Modules\Tenant\App\Http\Requests\Admin\TenantOwner\UpdateTenantOwnerRequest;
use Modules\Tenant\App\Http\Requests\Admin\WorkingHours\UpdateWorkingHoursRequest;
use Modules\Tenant\App\resources\Admin\Tenant\BaseTenant\BaseTenantCollection;
use Modules\Tenant\App\resources\Admin\Tenant\BaseTenant\BaseTenantDropdownCollection;
use Modules\Tenant\App\resources\Admin\Tenant\BaseTenant\BaseTenantDropdownResource;
use Modules\Tenant\App\resources\Admin\Tenant\TenantResource;

class TenantController extends Controller
{
    use ApiResponseTrait;

    protected $tenantService;


    protected $_config;

    protected $guard;

    /**
     * Constructor for TenantController
     *
     * @param  TenantServiceInterface  $tenantService  Service for handling tenant operations
     */
    public function __construct(TenantServiceInterface $tenantService)
    {
        $this->guard = 'admin-api';
        request()->merge(['token' => 'true']);
        Auth::setDefaultDriver($this->guard);
        $this->_config = request('_config');
        $this->tenantService = $tenantService;
        // permissions
        $this->middleware('auth:'.$this->guard);
        $this->middleware(['permission:tenants.show'])->only(['index', 'show']);
        $this->middleware(['permission:tenants.create'])->only(['store', 'importTenants', 'validateImportTenants']);
        $this->middleware(['permission:tenants.update'])->only(['update', 'show', 'updateWorkingHours', 'updateOwners', 'toggleStatus']);
        $this->middleware(['permission:tenants.destroy'])->only(['destroy']);
        $this->middleware(['permission:tenants.export'])->only(['exportTenants']);
    }

    /**
     * Display a listing of tenants
     *
     * @return \Illuminate\Http\JsonResponse Returns paginated collection of tenants
     *
     * @throws \Exception When something goes wrong retrieving the tenants
     */
    public function index()
    {
        try {
            $with = [];
            $withCount = ['users'];
            $selected = ['id', 'code', 'image', 'type', 'status', 'created_at'];
            $filters = $this->tenantListFilters();
            $perPage = $this->perPage();
            $data = $this->tenantService->list($filters, $with, $selected, withCount: $withCount, perPage: $perPage);

            return $this->successResponse(new BaseTenantCollection($data));
        } catch (Exception $e) {
            return $this->errorResponse(
                [$e->getMessage()],
                __('app.something-went-wrong'),
                500
            );
        }
    }

    public function listDropdown()
    {
        try {
            $with = [];
            $withCount = [];
            $selected = ['id', 'code', 'image'];
            $filters = $this->tenantListFilters();
            $data = $this->tenantService->list($filters, $with, $selected, withCount: $withCount, perPage: $this->perPage());

            if ($data instanceof LengthAwarePaginator) {
                return $this->successResponse(new BaseTenantDropdownCollection($data));
            }

            return $this->successResponse(BaseTenantDropdownResource::collection($data));
        } catch (Exception $e) {
            return $this->errorResponse(
                [$e->getMessage()],
                __('app.something-went-wrong'),
                500
            );
        }
    }

    /**
     * Store a newly created car brand
     *
     * @param  StoreTenantRequest  $request  The validated request data
     * @return \Illuminate\Http\JsonResponse Returns success/error message
     *
     * @throws \Exception When creation fails
     */
    public function store(StoreTenantRequest $request)
    {
        try {
            $data = $request->validated();
            $created = $this->tenantService->create($data);

            if (! $created) {
                return $this->messageResponse(
                    __('tenant::app.admin.tenants.created-failed'),
                    false,
                    400
                );
            }

            return $this->messageResponse(
                __('tenant::app.admin.tenants.created-successfully'),
                true,
                201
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
     * Show details of a specific tenant
     *
     * @param  string  $id  The ID of the tenant
     * @return \Illuminate\Http\JsonResponse Returns tenant resource
     *
     * @throws ModelNotFoundException When tenant not found
     * @throws \Exception When something else goes wrong
     */
    public function show($id)
    {
        try {
            $with = [
            /* 'owners',
                'workingDays',
                'dayOff',
                'createdBy',
                'updatedBy',
            */];
            $withCount = ['users'];
            $selected = [];
            $data = $this->tenantService->find((int) $id, $with, $selected, withCount: $withCount);
            if (! $data) {
                return $this->errorResponse(
                    [],
                    __('app.not-found'),
                    404
                );
            }

            return $this->successResponse(new TenantResource($data));
        } catch (Exception $e) {
            if ($e instanceof ModelNotFoundException) {
                return $this->errorResponse(
                    [$e->getMessage()],
                    __('app.not-found'),
                    404
                );
            }

            return $this->errorResponse(
                [$e->getMessage()],
                __('app.something-went-wrong'),
                500
            );
        }
    }

    /**
     * Update a specific tenant
     *
     * @param  UpdateTenantRequest  $request  The validated request data
     * @param  string  $id  The ID of the tenant to update
     * @return \Illuminate\Http\JsonResponse Returns success/error message
     *
     * @throws \Exception When update fails
     */
    public function update(UpdateTenantRequest $request, $id)
    {
        try {
            $data = $request->validated();

            $updated = $this->tenantService->update($id, $data);

            if (! $updated) {
                return $this->messageResponse(
                    __('tenant::app.admin.tenants.updated-failed'),
                    false,
                    400
                );
            }

            return $this->messageResponse(
                __('tenant::app.admin.tenants.updated-successfully'),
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
                [$e->getMessage()],
                __('app.something-went-wrong'),
                500
            );
        }
    }

    /**
     * Soft delete a specific tenant
     *
     * @param  string  $id  The ID of the tenant to delete
     * @return \Illuminate\Http\JsonResponse Returns success/error message
     *
     * @throws \Exception When deletion fails
     */
    public function destroy($id)
    {
        try {
            $deleted = $this->tenantService->delete($id);

            if (! $deleted) {
                return $this->messageResponse(
                    __('tenant::app.admin.tenants.deleted-failed'),
                    false,
                    400
                );
            }

            return $this->messageResponse(
                __('tenant::app.admin.tenants.deleted-successfully'),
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
                [$e->getMessage()],
                __('app.something-went-wrong'),
                500
            );
        }
    }

    /**
     * Update the working hours of a tenant
     *
     * @param  UpdateWorkingHoursRequest  $request  The validated request data
     * @param  string  $id  The ID of the tenant to update
     * @return \Illuminate\Http\JsonResponse Returns success/error message
     *
     * @throws \Exception When update fails
     */
    public function updateWorkingHours(UpdateWorkingHoursRequest $request, $id)
    {
        try {
            $data = $request->validated();
            $updated = $this->tenantService->updateWorkingHours($id, $data);
            if (! $updated) {
                return $this->errorResponse([], __('app.not-found'), 404);
            }

            return $this->messageResponse(
                __('tenant::app.admin.tenants.updated-successfully'),
                true,
                200
            );
        } catch (\Exception $e) {
            return $this->errorResponse([$e->getMessage()], __('app.something-went-wrong'), 500);
        }
    }

    public function updateOwners(UpdateTenantOwnerRequest $request, $id)
    {
        try {
            $data = $request->validated();
            $updated = $this->tenantService->updateOwners($id, $data);

            return $this->messageResponse(
                __('tenant::app.admin.tenants.updated-successfully'),
                true,
                200
            );
        } catch (\Exception $e) {
            return $this->errorResponse([$e->getMessage()], __('app.something-went-wrong'), 500);
        }
    }

    /**
     * Import tenants from Excel/CSV file.
     */
    public function importTenants(ImportTenantsRequest $request)
    {
        try {
            $result = $this->tenantService->importTenants(
                $request->getFile(),
                $request->getChunkSize(),
                $request->getOverride()
            );

            return $this->handleImportResult($result);
        } catch (Exception $e) {
            return $this->errorResponse(
                [$e->getMessage()],
                __('app.something-went-wrong'),
                500
            );
        }
    }

    /**
     * Validate tenant import without persisting (dry-run).
     */
    public function validateImportTenants(ImportTenantsRequest $request)
    {
        try {
            $result = $this->tenantService->validateImportTenants(
                $request->getFile(),
                $request->getChunkSize(),
                $request->getOverride()
            );

            return $this->handleImportResult($result);
        } catch (Exception $e) {
            return $this->errorResponse(
                [$e->getMessage()],
                __('app.something-went-wrong'),
                500
            );
        }
    }

    /**
     * Export tenants to Excel file and download directly.
     */
    public function exportTenants()
    {
        try {
            $result = $this->tenantService->exportTenants(
                request()->all(),
                1000
            );

            return $this->handleExportResult($result);
        } catch (Exception $e) {
            return $this->errorResponse(
                [$e->getMessage()],
                __('app.something-went-wrong'),
                500
            );
        }
    }

    public function toggleStatus($id)
    {
        try {
            $updated = $this->tenantService->toggleStatus($id);
            if (! $updated) {
                return $this->messageResponse(
                    __('tenant::app.admin.tenants.updated-failed'),
                    false,
                    400
                );
            }

            return $this->messageResponse(
                __('tenant::app.admin.tenants.updated-successfully'),
                true,
                200
            );
        } catch (Exception $e) {
            return $this->errorResponse([$e->getMessage()], __('app.something-went-wrong'), 500);
        }
    }


    private function tenantListFilters(): array
    {
        return request()->only(['search', 'type', 'status']);
    }

    private function perPage(): int
    {
        return (int) request()->get('per_page', config('app.pagination.per_page'));
    }

    private function handleImportResult(array $result)
    {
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

    private function handleExportResult($result)
    {
        if (! is_array($result)) {
            return $result;
        }

        return $this->handleImportResult($result);
    }
}
