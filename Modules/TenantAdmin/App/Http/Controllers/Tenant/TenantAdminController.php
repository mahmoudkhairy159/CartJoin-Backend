<?php

namespace Modules\TenantAdmin\App\Http\Controllers\Tenant;

use App\Http\Controllers\Controller;
use App\Traits\ApiResponseTrait;
use Exception;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\Auth;
use Modules\TenantAdmin\App\Contracts\TenantAdminServiceInterface;
use Modules\TenantAdmin\App\Http\Requests\Admin\TenantAdmin\ImportTenantAdminsRequest;
use Modules\TenantAdmin\App\Http\Requests\Tenant\TenantAdmin\StoreTenantAdminRequest;
use Modules\TenantAdmin\App\Http\Requests\Tenant\TenantAdmin\UpdateTenantAdminRequest;
use Modules\TenantAdmin\App\resources\Tenant\TenantAdmin\TenantAdminCollection;
use Modules\TenantAdmin\App\resources\Tenant\TenantAdmin\TenantAdminResource;

class TenantAdminController extends Controller
{
    use ApiResponseTrait;

    protected TenantAdminServiceInterface $tenantAdminService;

    protected $_config;

    protected $guard;

    protected $tenantID;

    public function __construct(TenantAdminServiceInterface $tenantAdminService)
    {

        $this->guard = 'tenant-api';
        if (! request()->has('token') || request()->input('token') === 'true') {
            
        }
        Auth::setDefaultDriver($this->guard);
        $this->_config = request('_config');
        $this->tenantAdminService = $tenantAdminService;
        $this->tenantID = Auth::guard('tenant-api')->user()?->tenant_id;
        request()->merge(['tenant_id' => $this->tenantID]);
        // permissions
        $this->middleware('auth:'.$this->guard);
        $this->middleware(['tenantPermission:tenant-admins.show'])->only(['index', 'show']);
        $this->middleware(['tenantPermission:tenant-admins.create'])->only(['store', 'importTenantAdmins', 'validateImportTenantAdmins']);
        $this->middleware(['tenantPermission:tenant-admins.update'])->only(['update']);
        $this->middleware(['tenantPermission:tenant-admins.destroy'])->only(['destroy', 'deactivateAdmin']);
        $this->middleware(['tenantPermission:tenant-admins.export'])->only(['exportTenantAdmins']);
    }

    /**
     * Display a listing of the resource.
     */
    public function index()
    {
        try {
            request()->merge(['tenantId' => $this->tenantID]);
            $with = ['role'];
            $withCount = [];
            $selected = ['id', 'tenant_id', 'birth_date', 'role_id', 'name', 'email', 'image', 'status', 'blocked'];
            $filters = request()->only(['search', 'tenantId', 'roleId', 'status', 'blocked']);
            $perPage = request()->get('per_page', config('app.pagination.per_page'));
            $data = $this->tenantAdminService->list($filters, $with, $selected, withCount: $withCount, perPage: $perPage);
            $data = $this->tenantAdminService->list(request()->all(), $with);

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
            request()->merge(['tenantId' => $this->tenantID]);
            $data = $request->validated();
            $created = $this->tenantAdminService->create($data);

            if ($created) {
                return $this->messageResponse(
                    __('tenantadmin::app.tenant.tenant_users.created-successfully'),
                    true,
                    201
                );
            }

            return $this->messageResponse(
                __('tenantadmin::app.tenant.tenant_users.created-failed'),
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
            request()->merge(['tenantId' => $this->tenantID]);
            $with = ['role', 'tenant'];
            $data = $this->tenantAdminService->find((int) $id, $with);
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
            request()->merge(['tenantId' => $this->tenantID]);
            $tenantAdmin = $this->tenantAdminService->find((int) $id);
            if (! $tenantAdmin) {
                return abort(404);
            }

            $data = $request->validated();

            if (! isset($data['password']) || ! $data['password']) {
                unset($data['password']);
            }
            if ($data['blocked'] == 0) {
                $data['login_attempts'] = 0;
            }
            $updated = $this->tenantAdminService->update((int) $id, $data);

            if ($updated) {
                return $this->messageResponse(
                    __('tenantadmin::app.tenant.tenant_users.updated-successfully'),
                    true,
                    200
                );
            }

            return $this->messageResponse(
                __('tenantadmin::app.tenant.tenant_users.updated-failed'),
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

            request()->merge(['tenantId' => $this->tenantID]);

            $tenantAdmin = $this->tenantAdminService->find((int) $id);
            if (! $tenantAdmin) {
                return abort(404);
            }
            $deleted = $this->tenantAdminService->delete((int) $id);

            if ($deleted) {
                return $this->messageResponse(
                    __('tenantadmin::app.tenant.tenant_users.deleted-successfully'),
                    true,
                    200
                );
            }

            return $this->messageResponse(
                __('tenantadmin::app.tenant.tenant_users.deleted-failed'),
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
     * Import tenant admins from Excel/CSV file for this tenant.
     */
    public function importTenantAdmins(ImportTenantAdminsRequest $request)
    {
        try {
            $result = $this->tenantAdminService->import(
                $request->getFile(),
                $request->getChunkSize(),
                $this->tenantID,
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
                $this->tenantID,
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
     * deactivate the specified admin from storage.
     */
    public function deactivateAdmin(int $id)
    {
        try {
            $deleted = $this->tenantAdminService->deactivateAdmin($id);

            if ($deleted) {
                return $this->messageResponse(
                    __('tenantadmin::app.tenant.tenant_users.deactivated-successfully'),
                    true,
                    200
                );
            }

            return $this->messageResponse(
                __('tenantadmin::app.tenant.tenant_users.deactivated-failed'),
                false,
                400
            );
        } catch (Exception $e) {
            if ($e->getMessage() === 'Admin not found') {
                return $this->errorResponse(
                    [],
                    __('tenantadmin::app.tenant.tenant_users.not-found'),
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
