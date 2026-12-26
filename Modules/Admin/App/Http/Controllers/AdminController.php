<?php

declare(strict_types=1);

namespace Modules\Admin\App\Http\Controllers;

use App\Support\AdminDropdown;
use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use Modules\Admin\App\Contracts\AdminServiceInterface;
use Modules\Admin\App\Exceptions\AdminPrivilegeDeniedException;
use Modules\Admin\App\Http\Requests\Admin\ExportAdminsRequest;
use Modules\Admin\App\Http\Requests\Admin\ImportAdminsRequest;
use Modules\Admin\App\Http\Requests\Admin\StoreAdminRequest;
use Modules\Admin\App\Http\Requests\Admin\UpdateAdminRequest;
use Modules\Admin\App\resources\Admin\AdminCollection;
use Modules\Admin\App\resources\Admin\AdminDropdownCollection;
use Modules\Admin\App\resources\Admin\AdminResource;
use Modules\BaseModule\App\Http\Controllers\BaseController;
use Symfony\Component\HttpFoundation\StreamedResponse;

class AdminController extends BaseController
{
    public function __construct(
        protected AdminServiceInterface $adminService
    ) {
        $this->guard = 'admin-api';

        Auth::setDefaultDriver($this->guard);
        $this->_config = request('_config') ?? [];

        // permissions
        $this->middleware('auth:'.$this->guard);
        $this->middleware(['permission:admins.show'])->only(['index', 'show']);
        $this->middleware(['permission:admins.create'])->only(['store']);
        $this->middleware(['permission:admins.update'])->only(['update', 'toggleIsActive']);
        $this->middleware(['permission:admins.destroy'])->only(['destroy']);
        $this->middleware(['permission:admins.deactivate'])->only(['deactivateAdmin']);
        $this->middleware(['permission:admins.reactivate'])->only(['reactivateAdmin']);
        $this->middleware(['permission:admins.export'])->only(['exportAdmins', 'exportAdminsStatus', 'downloadExportedAdmins']);
        $this->middleware(['permission:admins.import'])->only(['importAdmins', 'validateImportAdmins', 'importPreviewStatus']);
    }

    protected string $guard;

    protected array $_config;

    protected function getService(): AdminServiceInterface
    {
        return $this->adminService;
    }

    protected function resourceClass(): string
    {
        return AdminResource::class;
    }

    protected function collectionClass(): string
    {
        return AdminCollection::class;
    }

    protected function indexFilters(Request $request): array
    {
        return $request->only(['search', 'isActive', 'roleId', 'blocked']);
    }

    protected function indexWith(): array
    {
        return ['role.translations'];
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
            'blocked',
            'role_id',
            'last_login_at',
        ];
    }

    protected function showWith(): array
    {
        return ['role.translations'];
    }

    protected function createdMessage(): string
    {
        return __('admin::app.admins.created-successfully');
    }

    protected function updatedMessage(): string
    {
        return __('admin::app.admins.updated-successfully');
    }

    protected function deletedMessage(): string
    {
        return __('admin::app.admins.deleted-successfully');
    }

    protected function notFoundMessage(): string
    {
        return __('admin::app.admins.not-found');
    }

    /**
     * Display a listing of the resource.
     */
    public function index(Request $request): JsonResponse
    {
        return $this->handleIndex($request);
    }

    public function listDropdown()
    {
        try {
            $filters = request()->only(['search', 'isActive', 'roleId', 'blocked']);
            $with = [];
            $selected = ['id', 'name', 'image'];
            $withCount = [];
            $data = $this->adminService->getAll($filters, $with, $selected, perPage: AdminDropdown::perPageFromRequestDefault(10), withCount: $withCount);

            return $this->successResponse(new AdminDropdownCollection($data));
        } catch (\Exception $e) {
            return $this->internalServerErrorResponse($e);
        }
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(StoreAdminRequest $request): JsonResponse
    {
        try {
            $this->adminService->createOne($request->validated());

            return $this->messageResponse($this->createdMessage(), true, 201);
        } catch (AdminPrivilegeDeniedException $e) {
            return $this->errorResponse([], $e->getMessage(), 403);
        } catch (\Exception $e) {
            return $this->internalServerErrorResponse($e);
        }
    }

    /**
     * Show the specified resource.
     */
    public function show(int $id): JsonResponse
    {
        return $this->handleShow($id);
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(UpdateAdminRequest $request, int $id): JsonResponse
    {
        try {
            $this->adminService->updateOne($request->validated(), $id);

            return $this->messageResponse($this->updatedMessage(), true, 200);
        } catch (AdminPrivilegeDeniedException $e) {
            return $this->errorResponse([], $e->getMessage(), 403);
        } catch (\Exception $e) {
            return $this->handleNotFoundException($e);
        }
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(int $id): JsonResponse
    {
        try {
            $this->adminService->deleteOne($id);

            return $this->messageResponse($this->deletedMessage(), true, 200);
        } catch (AdminPrivilegeDeniedException $e) {
            return $this->errorResponse([], $e->getMessage(), 403);
        } catch (\Exception $e) {
            return $this->handleNotFoundException($e);
        }
    }

    /**
     * Deactivate the specified admin (idempotent): always targets is_active = 0.
     *
     * BUG-002: this previously called toggleIsActive(), which flipped 1⇄0 and
     * could reactivate an account on retry/double-click. It now sets an explicit
     * state, so repeated requests leave the target inactive. The `changed` flag
     * distinguishes a real deactivation from an already-inactive no-op so clients
     * can retry safely.
     */
    public function deactivateAdmin(int $id)
    {
        try {
            $result = $this->adminService->deactivateAdmin($id);

            return $this->messageResponse(
                $result['changed']
                    ? __('admin::app.admins.deactivated-successfully')
                    : __('admin::app.admins.already-deactivated'),
                true,
                200
            );
        } catch (AdminPrivilegeDeniedException $e) {
            return $this->errorResponse([], $e->getMessage(), 403);
        } catch (\Exception $e) {
            return $this->handleNotFoundException($e);
        }
    }

    /**
     * Reactivate the specified admin (idempotent): always targets is_active = 1.
     *
     * The distinct, separately-authorized counterpart to deactivate() (BUG-002):
     * reactivation can never occur through the deactivate route.
     */
    public function reactivateAdmin(int $id)
    {
        try {
            $result = $this->adminService->reactivateAdmin($id);

            return $this->messageResponse(
                $result['changed']
                    ? __('admin::app.admins.reactivated-successfully')
                    : __('admin::app.admins.already-active'),
                true,
                200
            );
        } catch (AdminPrivilegeDeniedException $e) {
            return $this->errorResponse([], $e->getMessage(), 403);
        } catch (\Exception $e) {
            return $this->handleNotFoundException($e);
        }
    }

    /**
     * Toggle the specified admin's active status (1 ⇄ 0). NOT idempotent.
     *
     * This is an explicit, honestly named toggle endpoint, distinct from the
     * idempotent deactivate/reactivate routes (BUG-002). Gated under the
     * `admins.update` permission, matching every sibling module's convention.
     */
    public function toggleIsActive(int $id)
    {
        try {
            $result = $this->adminService->toggleIsActive($id);

            return $this->messageResponse(
                $result['is_active'] === 1
                    ? __('admin::app.admins.activated-successfully')
                    : __('admin::app.admins.deactivated-successfully'),
                true,
                200
            );
        } catch (AdminPrivilegeDeniedException $e) {
            return $this->errorResponse([], $e->getMessage(), 403);
        } catch (\Exception $e) {
            return $this->handleNotFoundException($e);
        }
    }

    /**
     * Import admins from Excel/CSV file.
     */
    public function importAdmins(ImportAdminsRequest $request): JsonResponse
    {
        try {
            $result = $this->adminService->import(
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
     * Queue an import dry-run preview (PERF-001). Returns a job id for
     * polling /admins/import/validate/{job}/status — the workbook is never
     * parsed inside this request.
     */
    public function validateImportAdmins(ImportAdminsRequest $request): JsonResponse
    {
        try {
            $result = $this->adminService->validateImport(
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
            $this->adminService->showExportJob($job, $this->authId())
        );
    }

    /**
     * Queue a admins Excel export (PERF-001). Returns a job id for polling
     * /admins/export/{job}/status and downloading /admins/export/{job}/download
     * once complete — the workbook is never generated inside this request.
     */
    public function exportAdmins(ExportAdminsRequest $request): JsonResponse
    {
        try {
            $result = $this->adminService->export(
                $request->validated(),
                1000,
                $this->authId(),
            );

            return $this->handleExportJobResult($result);
        } catch (\Exception $e) {
            return $this->internalServerErrorResponse($e);
        }
    }

    public function exportAdminsStatus(string $job): JsonResponse
    {
        return $this->handleImportResult(
            $this->adminService->showExportJob($job, $this->authId())
        );
    }

    public function downloadExportedAdmins(string $job): JsonResponse|StreamedResponse
    {
        $result = $this->adminService->downloadExportJob($job, $this->authId());

        if (! $result['success']) {
            return $this->errorResponse($result['errors'] ?? [], $result['message'], 404);
        }

        $disk = Storage::disk($result['disk']);
        if (! $disk instanceof FilesystemAdapter) {
            return $this->errorResponse([], __('admin::app.export.failed_to_start'), 500);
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
}
