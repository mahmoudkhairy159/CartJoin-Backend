<?php

declare(strict_types=1);

namespace Modules\Admin\App\Http\Controllers;

use App\Support\AdminDropdown;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Modules\Admin\App\Contracts\AdminServiceInterface;
use Modules\Admin\App\Http\Requests\Admin\ImportAdminsRequest;
use Modules\Admin\App\Http\Requests\Admin\StoreAdminRequest;
use Modules\Admin\App\Http\Requests\Admin\UpdateAdminRequest;
use Modules\Admin\App\resources\Admin\AdminCollection;
use Modules\Admin\App\resources\Admin\AdminDropdownCollection;
use Modules\Admin\App\resources\Admin\AdminResource;
use Modules\BaseModule\App\Http\Controllers\BaseController;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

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
        $this->middleware(['permission:admins.export'])->only(['exportAdmins']);
        $this->middleware(['permission:admins.import'])->only(['importAdmins', 'validateImportAdmins']);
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
        return ['role'];
    }

    protected function showWith(): array
    {
        return ['role'];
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
        return $this->handleStore($request);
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
        return $this->handleUpdate($request, $id);
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(int $id): JsonResponse
    {
        return $this->handleDestroy($id);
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
     * Validate admin import without persisting (dry-run).
     */
    public function validateImportAdmins(ImportAdminsRequest $request): JsonResponse
    {
        try {
            $result = $this->adminService->validateImport(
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
     * Export admins to Excel file and download directly.
     */
    public function exportAdmins(): JsonResponse|BinaryFileResponse
    {
        return $this->handleExport(1000);
    }
}
