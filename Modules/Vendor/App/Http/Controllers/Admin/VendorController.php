<?php

declare(strict_types=1);

namespace Modules\Vendor\App\Http\Controllers\Admin;

use App\Support\AdminDropdown;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Modules\BaseModule\App\Http\Controllers\BaseController;
use Modules\Vendor\App\Contracts\VendorServiceInterface;
use Modules\Vendor\App\Http\Requests\Admin\Vendor\ImportVendorsRequest;
use Modules\Vendor\App\Http\Requests\Admin\Vendor\StoreVendorRequest;
use Modules\Vendor\App\Http\Requests\Admin\Vendor\UpdateVendorRequest;
use Modules\Vendor\App\resources\Admin\Vendor\VendorCollection;
use Modules\Vendor\App\resources\Admin\Vendor\VendorDropdownCollection;
use Modules\Vendor\App\resources\Admin\Vendor\VendorResource;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class VendorController extends BaseController
{
    protected string $guard;

    protected array $_config;

    public function __construct(
        protected VendorServiceInterface $vendorService
    ) {
        $this->guard = 'admin-api';

        Auth::setDefaultDriver($this->guard);
        $this->_config = request('_config') ?? [];

        $this->middleware('auth:'.$this->guard);
        $this->middleware(['permission:vendors.show'])->only(['index', 'show', 'listDropdown']);
        $this->middleware(['permission:vendors.create'])->only(['store']);
        $this->middleware(['permission:vendors.update'])->only(['update', 'show', 'toggleIsActive']);
        $this->middleware(['permission:vendors.destroy'])->only(['destroy']);
        $this->middleware(['permission:vendors.export'])->only(['exportVendors']);
        $this->middleware(['permission:vendors.import'])->only(['importVendors', 'validateImportVendors']);
    }

    protected function getService(): VendorServiceInterface
    {
        return $this->vendorService;
    }

    protected function resourceClass(): string
    {
        return VendorResource::class;
    }

    protected function collectionClass(): string
    {
        return VendorCollection::class;
    }

    protected function indexFilters(Request $request): array
    {
        return $request->only(['search', 'isActive']);
    }

    protected function indexWith(): array
    {
        return ['translations'];
    }

    protected function indexSelected(): array
    {
        return ['id', 'slug', 'email', 'phone', 'logo', 'website', 'is_active', 'created_at'];
    }

    protected function showWith(): array
    {
        return ['translations', 'tenantVendors'];
    }

    protected function createdMessage(): string
    {
        return __('vendor::app.admin.vendors.created-successfully');
    }

    protected function updatedMessage(): string
    {
        return __('vendor::app.admin.vendors.updated-successfully');
    }

    protected function deletedMessage(): string
    {
        return __('vendor::app.admin.vendors.deleted-successfully');
    }

    protected function notFoundMessage(): string
    {
        return __('vendor::app.admin.vendors.not-found');
    }

    public function index(Request $request): JsonResponse
    {
        return $this->handleIndex($request);
    }

    public function listDropdown(): JsonResponse
    {
        try {
            $filters = request()->only(['search', 'isActive']);
            $with = [];
            $selected = ['id', 'slug', 'logo'];
            $withCount = [];
            $data = $this->vendorService->getAll(
                $filters,
                $with,
                $selected,
                perPage: AdminDropdown::perPageFromRequestDefault(10),
                withCount: $withCount
            );

            return $this->successResponse(new VendorDropdownCollection($data));
        } catch (\Exception $e) {
            return $this->internalServerErrorResponse($e);
        }
    }

    public function store(StoreVendorRequest $request): JsonResponse
    {
        return $this->handleStore($request);
    }

    public function show(int $id): JsonResponse
    {
        return $this->handleShow($id);
    }

    public function update(UpdateVendorRequest $request, int $id): JsonResponse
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
            $isActive = $this->vendorService->toggleIsActive($id);

            if ($isActive) {
                return $this->messageResponse(
                    __('vendor::app.admin.vendors.is-active-updated-successfully'),
                    true,
                    200
                );
            }

            return $this->messageResponse(
                __('vendor::app.admin.vendors.deactivated-failed'),
                false,
                400
            );
        } catch (\Exception $e) {
            return $this->handleNotFoundException($e);
        }
    }

    public function importVendors(ImportVendorsRequest $request): JsonResponse
    {
        try {
            $result = $this->vendorService->import(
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

    public function validateImportVendors(ImportVendorsRequest $request): JsonResponse
    {
        try {
            $result = $this->vendorService->validateImport(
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

    public function exportVendors(): JsonResponse|BinaryFileResponse
    {
        return $this->handleExport(1000);
    }
}
