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
use Modules\Subscription\App\Contracts\MerchantOnboardingServiceInterface;
use Modules\Subscription\App\Exceptions\OfferUnavailableException;
use Modules\Tenant\App\Contracts\TenantLifecycleServiceInterface;
use Modules\Tenant\App\Contracts\TenantServiceInterface;
use Modules\Tenant\App\Exceptions\TenantFinanceHistoryRetained;
use Modules\Tenant\App\Exceptions\TenantLifecycleConflict;
use Modules\Tenant\App\Http\Requests\Admin\ExportTenantsRequest;
use Modules\Tenant\App\Http\Requests\Admin\Tenant\ChangeTenantLifecycleRequest;
use Modules\Tenant\App\Http\Requests\Admin\Tenant\ImportTenantsRequest;
use Modules\Tenant\App\Http\Requests\Admin\Tenant\StoreTenantRequest;
use Modules\Tenant\App\Http\Requests\Admin\Tenant\UpdateTenantRequest;
use Modules\Tenant\App\Http\Requests\Admin\WorkingHours\UpdateWorkingHoursRequest;
use Modules\Tenant\App\resources\Admin\Tenant\BaseTenantDropdownCollection;
use Modules\Tenant\App\resources\Admin\Tenant\BaseTenantDropdownResource;
use Modules\Tenant\App\resources\Admin\Tenant\TenantCollection;
use Modules\Tenant\App\resources\Admin\Tenant\TenantResource;
use Modules\TenantAdmin\App\Http\Requests\Admin\TenantAdmin\UpdateTenantOwnerRequest;
use Symfony\Component\HttpFoundation\StreamedResponse;

class TenantController extends BaseController
{
    protected $guard;

    protected $_config;

    /**
     * Constructor for TenantController
     *
     * @param  TenantServiceInterface  $tenantService  Service for handling tenant operations
     */
    public function __construct(
        protected TenantServiceInterface $tenantService,
        private readonly TenantLifecycleServiceInterface $lifecycle,
        private readonly MerchantOnboardingServiceInterface $onboarding,
    ) {
        $this->guard = 'admin-api';

        Auth::setDefaultDriver($this->guard);
        $this->_config = request('_config');
        // permissions
        $this->middleware('auth:'.$this->guard);
        $this->middleware(['permission:tenants.show'])->only(['index', 'show', 'listDropdown', 'lifecycleState']);
        $this->middleware(['permission:tenants.create'])->only(['store']);
        $this->middleware(['permission:tenants.update'])->only(['update', 'updateWorkingHours', 'updateOwners', 'toggleIsActive', 'changeLifecycle']);
        $this->middleware(['permission:tenants.destroy'])->only(['destroy', 'deletionPreview']);
        $this->middleware(['permission:tenants.export'])->only(['exportTenants', 'exportTenantsStatus', 'downloadExportedTenants']);
        $this->middleware(['permission:tenants.import'])->only(['importTenants', 'validateImportTenants', 'importPreviewStatus']);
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
        return TenantCollection::class;
    }

    protected function indexWith(): array
    {
        // BaseTenantDropdownResource / TenantResource render the translatable
        // name; without translations eager-loaded every row lazy-loads and
        // strict loading (preventLazyLoading outside production) 500s index
        // and listDropdown.
        return ['translations'];
    }

    protected function indexWithCount(): array
    {
        return ['users'];
    }

    protected function indexSelected(): array
    {
        // 'status' removed — column does not exist on tenants.
        return ['id', 'code', 'image', 'type', 'email', 'phone', 'is_active', 'archived_at', 'lifecycle_version', 'launch_required', 'launched_at', 'created_at', 'updated_at'];
    }

    protected function showWith(): array
    {
        // TenantResource already exposes working hours and owners behind
        // whenLoaded(), but nothing was ever eager-loaded — so the platform
        // dashboard's trading-hours and owners editors had to run "blind",
        // replacing the whole set without showing the operator what was there.
        // Loading them here is what makes those screens pre-fillable.
        // `workingHours.slots` is nested because WorkingHourResource reads each
        // slot's start/end time; without it every day lazy-loads its own slots.
        return ['workingHours.slots', 'owners', 'translations'];
    }

    protected function showSelected(): array
    {
        return [];
    }

    protected function showWithCount(): array
    {
        return ['users'];
    }

    protected function indexFilters(Request $request): array
    {
        // NOTE: 'status' was removed — the tenants table has no status column
        // (only is_active). Selecting/filtering it threw SQLSTATE column-not-found.
        return $request->only(['search', 'type', 'isActive', 'vendorId']);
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
            $with = $this->indexWith();
            $withCount = $this->indexWithCount();
            $selected = $this->indexSelected();
            $filters = $this->indexFilters(request());
            $id = request()->integer('id');
            if ($id > 0) {
                $filters['exactId'] = $id;
            }
            $data = $this->tenantService->getAll($filters, $with, $selected, withCount: $withCount, perPage: AdminDropdown::perPageFromRequestDefault(10));

            if ($data instanceof LengthAwarePaginator) {
                return $this->successResponse(new BaseTenantDropdownCollection($data));
            }

            return $this->successResponse(BaseTenantDropdownResource::collection($data));
        } catch (\Exception $e) {
            return $this->internalServerErrorResponse($e);
        }
    }

    /**
     * Create a staged tenant with optional package enrollment and first-owner setup.
     *
     * @param  StoreTenantRequest  $request  The validated request data
     * @return JsonResponse Returns success/error message
     */
    public function store(StoreTenantRequest $request): JsonResponse
    {
        $data = $request->validated();
        $key = $data['idempotency_key'] ?? null;
        unset($data['idempotency_key']);
        $platformAdmin = Auth::guard($this->guard)->user();

        try {
            if (isset($data['plan_id'], $data['owner'])) {
                foreach (['tenants.update', 'tenant-roles.create', 'tenant-admins.create', 'subscriptions.manage'] as $permission) {
                    if (! $platformAdmin->hasPermission($permission)) {
                        return $this->errorResponse([], __('auth.unauthorized'), 403);
                    }
                }

                $result = $this->onboarding->provisionFromPlatform($data, (int) $platformAdmin->id, $key);

                return $this->successResponse([
                    ...(new TenantResource($result['tenant']))->resolve($request),
                    'onboarding' => $result['onboarding'],
                    'owner_setup_reference' => $result['owner_setup_reference'],
                ], $this->createdMessage(), 201);
            }

            $tenant = $this->tenantService->provisionFromAdmin($data, (int) $platformAdmin->id, $key);

            return $this->successResponse(new TenantResource($tenant), $this->createdMessage(), 201);
        } catch (TenantLifecycleConflict $exception) {
            return $exception->render();
        } catch (OfferUnavailableException $exception) {
            return $this->errorResponse(['plan_id' => [$exception->getMessage()], 'code' => OfferUnavailableException::CODE], $exception->getMessage(), 422);
        } catch (ValidationException $exception) {
            return $this->errorResponse($exception->errors(), __('basemodule::app.validation-error-message'), 422);
        } catch (\Exception $exception) {
            return $this->internalServerErrorResponse($exception);
        }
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
            return $this->handleNotFoundException($e);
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
        } catch (TenantLifecycleConflict $e) {
            return $e->render();
        } catch (\Exception $e) {
            return $this->handleNotFoundException($e);
        }
    }

    /**
     * Permanently remove a tenant whose records have no retention blockers.
     *
     * @param  string  $id  The ID of the tenant to delete
     * @return JsonResponse Returns success/error message
     */
    public function destroy($id): JsonResponse
    {
        try {
            $this->lifecycle->deleteEmptyTenant((int) $id, Auth::guard($this->guard)->user());

            return $this->messageResponse(
                __('tenant::app.admin.tenants.deleted-successfully'),
                true,
                200
            );
        } catch (TenantFinanceHistoryRetained|TenantLifecycleConflict $e) {
            return $e->render();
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
            $updated = $this->tenantService->updateWorkingHours((int) $id, $data);
            if (! $updated) {
                return $this->errorResponse([], __('basemodule::app.not-found'), 404);
            }

            return $this->messageResponse(
                __('tenant::app.admin.tenants.updated-successfully'),
                true,
                200
            );
        } catch (ValidationException $e) {
            return $this->errorResponse(
                $e->errors(),
                __('basemodule::app.validation-error-message'),
                422
            );
        } catch (\Exception $e) {
            return $this->internalServerErrorResponse($e);
        }
    }

    public function updateOwners(UpdateTenantOwnerRequest $request, $id): JsonResponse
    {
        try {
            $data = $request->validated();
            $this->tenantService->updateOwners((int) $id, $data);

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
                null,
                $request->getOverride()
            );

            return $this->handleImportResult($result);
        } catch (\Exception $e) {
            return $this->internalServerErrorResponse($e);
        }
    }

    /**
     * Queue a tenant import dry-run preview (PERF-001). Returns a job id for
     * polling /tenants/import/validate/{job}/status — the workbook is never
     * parsed inside this request.
     */
    public function validateImportTenants(ImportTenantsRequest $request): JsonResponse
    {
        try {
            $result = $this->tenantService->validateImport(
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
            $this->tenantService->showExportJob($job, $this->authId())
        );
    }

    /**
     * Queue a tenants Excel export (PERF-001). Returns a job id for polling
     * /tenants/export/{job}/status and downloading /tenants/export/{job}/download
     * once complete — the workbook is never generated inside this request.
     */
    public function exportTenants(ExportTenantsRequest $request): JsonResponse
    {
        try {
            $result = $this->tenantService->export(
                $request->validated(),
                1000,
                $this->authId(),
            );

            return $this->handleExportJobResult($result);
        } catch (\Exception $e) {
            return $this->internalServerErrorResponse($e);
        }
    }

    public function exportTenantsStatus(string $job): JsonResponse
    {
        return $this->handleImportResult(
            $this->tenantService->showExportJob($job, $this->authId())
        );
    }

    public function downloadExportedTenants(string $job): JsonResponse|StreamedResponse
    {
        $result = $this->tenantService->downloadExportJob($job, $this->authId());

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

    public function toggleIsActive($id): JsonResponse
    {
        $this->lifecycle->state((int) $id);

        return (new TenantLifecycleConflict('lifecycle_command_required'))->render();
    }

    public function lifecycleState(int $id): JsonResponse
    {
        return $this->successResponse($this->lifecycle->state($id));
    }

    public function deletionPreview(int $id): JsonResponse
    {
        return $this->successResponse($this->lifecycle->deletionPreview($id));
    }

    public function changeLifecycle(ChangeTenantLifecycleRequest $request, int $id): JsonResponse
    {
        $actor = Auth::guard($this->guard)->user();
        $data = $request->validated();

        if ($data['action'] === 'archive' && ! $actor->hasPermission('tenants.destroy')) {
            return $this->errorResponse([], __('auth.unauthorized'), 403);
        }

        try {
            return $this->successResponse($this->lifecycle->change($id, $data['action'], $data['reason'], (int) $data['expected_version'], $actor));
        } catch (TenantLifecycleConflict $e) {
            return $e->render();
        }
    }
}
