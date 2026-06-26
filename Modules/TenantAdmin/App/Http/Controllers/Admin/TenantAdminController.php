<?php

namespace Modules\TenantAdmin\App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Traits\ApiResponseTrait;
use Exception;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\Auth;
use Modules\TenantAdmin\App\Contracts\TenantAdminServiceInterface;
use Modules\TenantAdmin\App\Http\Requests\Admin\TenantAdmin\ImportTenantAdminsRequest;
use Modules\TenantAdmin\App\Http\Requests\Admin\TenantAdmin\StoreTenantAdminRequest;
use Modules\TenantAdmin\App\Http\Requests\Admin\TenantAdmin\UpdateTenantAdminRequest;
use Modules\TenantAdmin\App\resources\Admin\TenantAdmin\TenantAdminCollection;
use Modules\TenantAdmin\App\resources\Admin\TenantAdmin\TenantAdminDropdownCollection;
use Modules\TenantAdmin\App\resources\Admin\TenantAdmin\TenantAdminDropdownResource;
use Modules\TenantAdmin\App\resources\Admin\TenantAdmin\TenantAdminResource;

class TenantAdminController extends Controller
{
    use ApiResponseTrait;

    protected TenantAdminServiceInterface $tenantAdminService;

    protected $_config;

    protected $guard;

    public function __construct(TenantAdminServiceInterface $tenantAdminService)
    {

        $this->guard = 'admin-api';
        if (! request()->has('token') || request()->input('token') === 'true') {
            
        }
        Auth::setDefaultDriver($this->guard);
        $this->_config = request('_config');
        $this->tenantAdminService = $tenantAdminService;
        // permissions
        $this->middleware('auth:'.$this->guard);
        $this->middleware(['permission:tenant-admins.show'])->only(['index', 'show']);
        $this->middleware(['permission:tenant-admins.create'])->only(['store', 'importTenantAdmins', 'validateImportTenantAdmins']);
        $this->middleware(['permission:tenant-admins.update'])->only(['update', 'restoreTenantAdminAccount']);
        $this->middleware(['permission:tenant-admins.destroy'])->only(['destroy', 'deactivateAdmin']);
        $this->middleware(['permission:tenant-admins.export'])->only(['exportTenantAdmins']);
    }

    /**
     * Display a listing of the resource.
     */
    public function index()
    {
        try {
            $with = ['role'];
            $withCount = [];
            $selected = $this->tenantAdminListSelectedColumns();
            $filters = $this->tenantAdminListFilters();
            $perPage = $this->perPage();
            $data = $this->tenantAdminService->getAll($filters, $with, $selected, withCount: $withCount, perPage: $perPage);

            return $this->successResponse(new TenantAdminCollection($data));
        } catch (Exception $e) {
            return $this->errorResponse(
                [$e->getMessage()],
                __('basemodule::app.something-went-wrong'),
                500
            );
        }
    }

    public function listDropdown()
    {
        try {
            $with = [];
            $withCount = [];
            $selected = ['id', 'name', 'image'];
            $filters = $this->tenantAdminListFilters();
            $data = $this->tenantAdminService->getAll($filters, $with, $selected, withCount: $withCount, perPage: $this->perPage());

            if ($data instanceof LengthAwarePaginator) {
                return $this->successResponse(new TenantAdminDropdownCollection($data));
            }

            return $this->successResponse(TenantAdminDropdownResource::collection($data));
        } catch (Exception $e) {
            return $this->errorResponse(
                [$e->getMessage()],
                __('basemodule::app.something-went-wrong'),
                500
            );
        }
    }

    /**
     * Display a listing of the tenant admins for a specific tenant.
     */
    public function indexTenantAdmins($tenantId)
    {
        try {
            $with = ['role'];
            $withCount = [];
            $selected = $this->tenantAdminListSelectedColumns();
            $filters = $this->tenantAdminListFilters();
            $perPage = $this->perPage();
            $data = $this->tenantAdminService->listTenantAdmins($tenantId, $filters, $with, $selected, withCount: $withCount, perPage: $perPage);

            return $this->successResponse(new TenantAdminCollection($data));
        } catch (Exception $e) {
            return $this->errorResponse(
                [$e->getMessage()],
                __('basemodule::app.something-went-wrong'),
                500
            );
        }
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(StoreTenantAdminRequest $request)
    {
        try {
            $data = $request->validated();
            $created = $this->tenantAdminService->createOne($data);

            if ($created) {
                return $this->messageResponse(
                    __('tenantadmin::app.admin.tenant_admins.created-successfully'),
                    true,
                    201
                );
            }

            return $this->messageResponse(
                __('tenantadmin::app.admin.tenant_admins.created-failed'),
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
            /* 'tenant',
                'role',
            */];
            $withCount = [];
            $selected = [];
            $data = $this->tenantAdminService->findOneById($id, $with, $selected, withCount: $withCount);
            if (! $data) {
                return $this->errorResponse(
                    [],
                    __('basemodule::app.not-found'),
                    404
                );
            }

            return $this->successResponse(new TenantAdminResource($data));
        } catch (Exception $e) {
            return $this->errorResponse(
                [$e->getMessage()],
                __('basemodule::app.something-went-wrong'),
                500
            );
        }
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(UpdateTenantAdminRequest $request, $id)
    {
        try {
            $tenantAdmin = $this->tenantAdminService->findOneById($id);
            if (! $tenantAdmin) {
                return $this->errorResponse(
                    [],
                    __('basemodule::app.not-found'),
                    404
                );
            }

            $data = $request->validated();

            if (! isset($data['password']) || ! $data['password']) {
                unset($data['password']);
            }
            if ($data['blocked'] == 0) {
                $data['login_attempts'] = 0;
            }
            $updated = $this->tenantAdminService->updateOne($data, $id);

            if ($updated) {
                return $this->messageResponse(
                    __('tenantadmin::app.admin.tenant_admins.updated-successfully'),
                    true,
                    200
                );
            }

            return $this->messageResponse(
                __('tenantadmin::app.admin.tenant_admins.updated-failed'),
                false,
                400
            );
        } catch (Exception $e) {
            if ($e instanceof ModelNotFoundException) {
                return $this->errorResponse(
                    [],
                    __('basemodule::app.not-found'),
                    404
                );
            }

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
            $tenantAdmin = $this->tenantAdminService->findOneById($id);
            if (! $tenantAdmin) {
                return $this->errorResponse(
                    [],
                    __('basemodule::app.not-found'),
                    404
                );
            }
            $deleted = $this->tenantAdminService->deleteOne($id);

            if ($deleted) {
                return $this->messageResponse(
                    __('tenantadmin::app.admin.tenant_admins.deleted-successfully'),
                    true,
                    200
                );
            }

            return $this->messageResponse(
                __('tenantadmin::app.admin.tenant_admins.deleted-failed'),
                false,
                400
            );

        } catch (Exception $e) {
            if ($e instanceof ModelNotFoundException) {
                return $this->errorResponse(
                    [],
                    __('basemodule::app.not-found'),
                    404
                );
            }

            return $this->errorResponse(
                [],
                __('basemodule::app.something-went-wrong'),
                500
            );
        }
    }

    /**
     * Import tenant admins from Excel/CSV file.
     */
    public function importTenantAdmins(ImportTenantAdminsRequest $request)
    {
        try {
            $result = $this->tenantAdminService->import(
                $request->getFile(),
                $request->getChunkSize(),
                null,
                $request->getOverride()
            );

            return $this->handleImportResult($result);
        } catch (Exception $e) {
            return $this->errorResponse(
                [$e->getMessage()],
                __('basemodule::app.something-went-wrong'),
                500
            );
        }
    }

    /**
     * Validate tenant admin import without persisting (dry-run).
     */
    public function validateImportTenantAdmins(ImportTenantAdminsRequest $request)
    {
        try {
            $result = $this->tenantAdminService->validateImport(
                $request->getFile(),
                $request->getChunkSize(),
                null,
                $request->getOverride()
            );

            return $this->handleImportResult($result);
        } catch (Exception $e) {
            return $this->errorResponse(
                [$e->getMessage()],
                __('basemodule::app.something-went-wrong'),
                500
            );
        }
    }

    /**
     * Export tenant admins to Excel file and download directly.
     */
    public function exportTenantAdmins()
    {
        try {
            $result = $this->tenantAdminService->export(
                request()->all(),
                1000
            );

            return $this->handleExportResult($result);
        } catch (Exception $e) {
            return $this->errorResponse(
                [$e->getMessage()],
                __('basemodule::app.something-went-wrong'),
                500
            );
        }
    }

    /**
     * deactivate the specified admin from storage.
     */
    public function deactivateAdmin(int $id)
    {
        try {
            $deleted = $this->tenantAdminService->deactivateAdmin($id);

            if ($deleted) {
                return $this->messageResponse(
                    __('admin::app.admins.deactivated-successfully'),
                    true,
                    200
                );
            }

            return $this->messageResponse(
                __('admin::app.admins.deactivated-failed'),
                false,
                400
            );
        } catch (Exception $e) {
            if ($e->getMessage() === 'Admin not found') {
                return $this->errorResponse(
                    [],
                    __('admin::app.admins.not-found'),
                    404
                );
            }

            return $this->errorResponse(
                [],
                __('basemodule::app.something-went-wrong'),
                500
            );
        }
    }

    /**
     * Restore tenant admin account
     */
    public function restoreTenantAdminAccount(int $id)
    {
        try {
            $restored = $this->tenantAdminService->restoreTenantAdminAccount($id);

            if (! $restored) {
                return $this->messageResponse(
                    __('tenantadmin::app.admin.tenant_admins.restored-failed'),
                    false,
                    400
                );
            }

            return $this->messageResponse(
                __('tenantadmin::app.admin.tenant_admins.restored-successfully'),
                true,
                200
            );
        } catch (Exception $e) {
            if ($e instanceof ModelNotFoundException) {
                return $this->errorResponse(
                    [],
                    __('basemodule::app.not-found'),
                    404
                );
            }

            return $this->errorResponse(
                [],
                __('basemodule::app.something-went-wrong'),
                500
            );
        }
    }

    private function tenantAdminListSelectedColumns(): array
    {
        return ['id', 'tenant_id', 'birth_date', 'role_id', 'name', 'email', 'image', 'status', 'blocked'];
    }

    private function tenantAdminListFilters(): array
    {
        return request()->only(['search', 'tenantId', 'roleId', 'status', 'blocked', 'deletedByUser']);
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
