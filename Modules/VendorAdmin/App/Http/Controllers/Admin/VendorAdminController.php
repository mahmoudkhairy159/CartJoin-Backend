<?php

declare(strict_types=1);

namespace Modules\VendorAdmin\App\Http\Controllers\Admin;

use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Auth;
use Modules\BaseModule\App\Http\Controllers\BaseController;
use Modules\BaseModule\App\Http\Requests\Admin\AdminResourceIndexRequest;
use Modules\VendorAdmin\App\Contracts\VendorAdminServiceInterface;
use Modules\VendorAdmin\App\Exceptions\VendorAdminPrivilegeDeniedException;
use Modules\VendorAdmin\App\Http\Requests\Admin\VendorAdmin\ExportVendorAdminsRequest;
use Modules\VendorAdmin\App\Http\Requests\Admin\VendorAdmin\ImportVendorAdminsRequest;
use Modules\VendorAdmin\App\Http\Requests\Admin\VendorAdmin\StoreVendorAdminRequest;
use Modules\VendorAdmin\App\Http\Requests\Admin\VendorAdmin\UpdateVendorAdminRequest;
use Modules\VendorAdmin\App\resources\Admin\VendorAdmin\VendorAdminCollection;
use Modules\VendorAdmin\App\resources\Admin\VendorAdmin\VendorAdminResource;
use Modules\VendorAdmin\App\Services\VendorStaffExportService;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class VendorAdminController extends BaseController
{
    protected string $guard;

    protected array $_config;

    public function __construct(
        protected VendorAdminServiceInterface $vendorAdminService
    ) {
        $this->guard = 'admin-api';

        Auth::setDefaultDriver($this->guard);
        $this->_config = request('_config') ?? [];

        $this->middleware('auth:'.$this->guard);
        $this->middleware(['permission:vendor-admins.show'])->only(['index', 'show', 'listDropdown', 'indexVendorAdmins']);
        $this->middleware(['permission:vendor-admins.create'])->only(['store']);
        $this->middleware(['permission:vendor-admins.update'])->only(['update', 'restoreVendorAdminAccount', 'toggleIsActive']);
        $this->middleware(['permission:vendor-admins.destroy'])->only(['destroy']);
        $this->middleware(['permission:vendor-admins.export'])->only(['exportVendorAdmins', 'exportStatus', 'downloadExport']);
        $this->middleware(['permission:vendor-admins.import'])->only(['importVendorAdmins', 'validateImportVendorAdmins']);
    }

    protected function getService(): VendorAdminServiceInterface
    {
        return $this->vendorAdminService;
    }

    protected function resourceClass(): string
    {
        return VendorAdminResource::class;
    }

    protected function collectionClass(): string
    {
        return VendorAdminCollection::class;
    }

    public const INDEX_FILTERS = ['search', 'vendorId', 'roleId', 'isActive', 'isOwner'];

    protected function indexWith(): array
    {
        return ['role.translations', 'vendor.translations'];
    }

    protected function indexSelected(): array
    {
        return ['id', 'vendor_id', 'role_id', 'name', 'email', 'phone', 'is_active', 'is_owner'];
    }

    protected function showWith(): array
    {
        return ['role.translations', 'vendor.translations', 'profile', 'address'];
    }

    protected function createdMessage(): string
    {
        return __('vendoradmin::app.admin.vendor_admins.created-successfully');
    }

    protected function updatedMessage(): string
    {
        return __('vendoradmin::app.admin.vendor_admins.updated-successfully');
    }

    protected function deletedMessage(): string
    {
        return __('vendoradmin::app.admin.vendor_admins.deleted-successfully');
    }

    protected function notFoundMessage(): string
    {
        return __('vendoradmin::app.admin.vendor_admins.not-found');
    }

    public function index(AdminResourceIndexRequest $request): JsonResponse
    {
        return $this->handleIndex($request);
    }

    public function indexVendorAdmins(AdminResourceIndexRequest $request, int $vendorId): JsonResponse
    {
        try {
            $filters = $this->indexFilters($request);
            $perPage = (int) $request->validated('per_page', config('app.pagination.per_page'));
            $data = $this->vendorAdminService->listVendorAdmins(
                $vendorId,
                $filters,
                ['role.translations'],
                $this->indexSelected(),
                withCount: [],
                perPage: $perPage
            );

            return $this->successResponse(new VendorAdminCollection($data));
        } catch (\Exception $e) {
            return $this->internalServerErrorResponse($e);
        }
    }

    public function store(StoreVendorAdminRequest $request): JsonResponse
    {
        return $this->handleStore($request);
    }

    public function show(int $id): JsonResponse
    {
        return $this->handleShow($id);
    }

    public function update(UpdateVendorAdminRequest $request, int $id): JsonResponse
    {
        return $this->handleUpdate($request, $id);
    }

    public function destroy(int $id): JsonResponse
    {
        return $this->handleDestroy($id);
    }

    public function toggleIsActive(int $id): JsonResponse
    {
        try {
            $isActive = $this->vendorAdminService->toggleIsActive($id);

            if ($isActive) {
                return $this->messageResponse(
                    __('vendoradmin::app.admin.vendor_admins.is-active-updated-successfully'),
                    true,
                    200
                );
            }

            return $this->messageResponse(
                __('vendoradmin::app.admin.vendor_admins.deactivated-failed'),
                false,
                400
            );
        } catch (\Exception $e) {
            return $this->handleNotFoundException($e);
        }
    }

    public function restoreVendorAdminAccount(int $id): JsonResponse
    {
        try {
            $this->vendorAdminService->restoreVendorAdminAccount($id);

            return $this->messageResponse(
                __('vendoradmin::app.admin.vendor_admins.restored-successfully'),
                true,
                200
            );
        } catch (\Exception $e) {
            return $this->handleNotFoundException($e);
        }
    }

    public function importVendorAdmins(ImportVendorAdminsRequest $request): JsonResponse
    {
        try {
            $result = $this->vendorAdminService->import(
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

    public function validateImportVendorAdmins(ImportVendorAdminsRequest $request): JsonResponse
    {
        try {
            $result = $this->vendorAdminService->validateImport(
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

    public function exportVendorAdmins(ExportVendorAdminsRequest $request, VendorStaffExportService $exports): JsonResponse
    {
        return $this->handleImportResult($exports->start($this->guard, $request->validated(), 1000))
            ->header('Cache-Control', 'private, no-store');
    }

    public function exportStatus(VendorStaffExportService $exports, string $job): JsonResponse
    {
        return $this->successResponse($exports->status($this->guard, $job))->header('Cache-Control', 'private, no-store');
    }

    public function downloadExport(VendorStaffExportService $exports, string $job): BinaryFileResponse
    {
        return $exports->download($this->guard, $job);
    }

    protected function internalServerErrorResponse(\Exception $e): JsonResponse
    {
        if ($e instanceof VendorAdminPrivilegeDeniedException) {
            return $this->errorResponse([], $e->getMessage(), 422);
        }

        return parent::internalServerErrorResponse($e);
    }
}
