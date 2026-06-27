<?php

declare(strict_types=1);

namespace Modules\TenantAdmin\App\Http\Controllers\Tenant;

use App\Http\Controllers\Controller;
use App\Traits\ApiResponseTrait;
use Exception;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\JsonResponse;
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

    protected string $guard;

    protected array $_config;

    protected ?int $tenantID;

    public function __construct(
        protected TenantAdminServiceInterface $tenantAdminService
    ) {
        $this->guard = 'tenant-api';

        Auth::setDefaultDriver($this->guard);
        $this->_config = request('_config') ?? [];
        $this->tenantID = Auth::guard('tenant-api')->user()?->tenant_id;
        request()->merge(['tenant_id' => $this->tenantID]);

        $this->middleware('auth:' . $this->guard);
        $this->middleware(['tenantPermission:tenant-admins.show'])->only(['index', 'show']);
        $this->middleware(['tenantPermission:tenant-admins.create'])->only(['store']);
        $this->middleware(['tenantPermission:tenant-admins.update'])->only(['update', 'show']);
        $this->middleware(['tenantPermission:tenant-admins.destroy'])->only(['destroy', 'deactivateAdmin']);
        $this->middleware(['tenantPermission:tenant-admins.export'])->only(['exportTenantAdmins']);
        $this->middleware(['tenantPermission:tenant-admins.import'])->only(['importTenantAdmins', 'validateImportTenantAdmins']);
    }

    public function index(): JsonResponse
    {
        try {
            $with = ['role'];
            $withCount = [];
            $selected = ['id', 'tenant_id', 'birth_date', 'role_id', 'name', 'email', 'image', 'status', 'blocked'];
            $filters = request()->only(['search', 'tenantId', 'roleId', 'status', 'blocked']);
            $filters['tenantId'] = $this->tenantID;
            $perPage = (int) request()->get('per_page', config('app.pagination.per_page'));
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

    public function store(StoreTenantAdminRequest $request): JsonResponse
    {
        try {
            $data = $request->validated();
            $created = $this->tenantAdminService->createOne($data);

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

    public function show(int $id): JsonResponse
    {
        try {
            $with = ['role', 'tenant', 'address'];
            $data = $this->tenantAdminService->findOneById($id, $with);

            return $this->successResponse(new TenantAdminResource($data));
        } catch (Exception $e) {
            if ($e instanceof ModelNotFoundException || $e->getCode() === 404) {
                return $this->errorResponse([], __('basemodule::app.not-found'), 404);
            }

            return $this->errorResponse(
                [$e->getMessage()],
                __('basemodule::app.something-went-wrong'),
                500
            );
        }
    }

    public function update(UpdateTenantAdminRequest $request, int $id): JsonResponse
    {
        try {
            $data = $request->validated();

            if (empty($data['password'])) {
                unset($data['password']);
            }

            if (isset($data['blocked']) && $data['blocked'] == 0) {
                $data['login_attempts'] = 0;
            }

            $updated = $this->tenantAdminService->updateOne($data, $id);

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
            if ($e instanceof ModelNotFoundException || $e->getCode() === 404) {
                return $this->errorResponse([], __('basemodule::app.not-found'), 404);
            }

            return $this->errorResponse(
                [$e->getMessage()],
                __('basemodule::app.something-went-wrong'),
                500
            );
        }
    }

    public function destroy(int $id): JsonResponse
    {
        try {
            $deleted = $this->tenantAdminService->deleteOne($id);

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
            if ($e instanceof ModelNotFoundException || $e->getCode() === 404) {
                return $this->errorResponse([], __('basemodule::app.not-found'), 404);
            }

            return $this->errorResponse(
                [],
                __('basemodule::app.something-went-wrong'),
                500
            );
        }
    }

    public function deactivateAdmin(int $id): JsonResponse
    {
        try {
            $this->tenantAdminService->deactivateAdmin($id);

            return $this->messageResponse(
                __('tenantadmin::app.tenant.tenant_users.deactivated-successfully'),
                true,
                200
            );
        } catch (Exception $e) {
            if ($e instanceof ModelNotFoundException || $e->getCode() === 404) {
                return $this->errorResponse([], __('tenantadmin::app.tenant.tenant_users.not-found'), 404);
            }

            return $this->errorResponse(
                [],
                __('basemodule::app.something-went-wrong'),
                500
            );
        }
    }

    public function exportTenantAdmins(): JsonResponse
    {
        try {
            $result = $this->tenantAdminService->export(request()->all(), 1000);

            return $this->handleExportResult($result);
        } catch (Exception $e) {
            return $this->errorResponse(
                [$e->getMessage()],
                __('basemodule::app.something-went-wrong'),
                500
            );
        }
    }

    public function importTenantAdmins(ImportTenantAdminsRequest $request): JsonResponse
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

    public function validateImportTenantAdmins(ImportTenantAdminsRequest $request): JsonResponse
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

    private function handleImportResult(array $result): JsonResponse
    {
        if (! $result['success']) {
            return $this->errorResponse(
                $result['errors'] ?? [],
                $result['message'],
                400
            );
        }

        return $this->successResponse($result['data'], $result['message']);
    }

    private function handleExportResult(mixed $result): JsonResponse
    {
        if (! is_array($result)) {
            return $result;
        }

        return $this->handleImportResult($result);
    }
}
