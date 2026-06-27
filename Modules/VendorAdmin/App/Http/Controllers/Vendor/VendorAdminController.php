<?php

declare(strict_types=1);

namespace Modules\VendorAdmin\App\Http\Controllers\Vendor;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Modules\BaseModule\App\Http\Controllers\BaseController;
use Modules\VendorAdmin\App\Contracts\VendorAdminServiceInterface;
use Modules\VendorAdmin\App\Http\Requests\Admin\VendorAdmin\ImportVendorAdminsRequest;
use Modules\VendorAdmin\App\Http\Requests\Vendor\VendorAdmin\StoreVendorAdminRequest;
use Modules\VendorAdmin\App\Http\Requests\Vendor\VendorAdmin\UpdateVendorAdminRequest;
use Modules\VendorAdmin\App\resources\Vendor\VendorAdmin\VendorAdminCollection;
use Modules\VendorAdmin\App\resources\Vendor\VendorAdmin\VendorAdminResource;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Vendor portal (vendor-api guard) staff management.
 *
 * Every query/mutation is force-scoped to the authenticated vendor's
 * organization (vendor_id from auth context, never the body). Cross-vendor
 * access maps to a 404, never a 403 (Principle I analogue).
 */
class VendorAdminController extends BaseController
{
    protected string $guard;

    protected array $_config;

    /**
     * Authenticated vendor admin's vendor_id. Derived from the resolved auth
     * context, never the request body.
     */
    protected ?int $vendorID;

    public function __construct(
        protected VendorAdminServiceInterface $vendorAdminService
    ) {
        $this->guard = 'vendor-api';

        Auth::setDefaultDriver($this->guard);
        $this->_config = request('_config') ?? [];
        $this->vendorID = Auth::guard('vendor-api')->user()?->vendor_id;

        $this->middleware('auth:'.$this->guard);
        $this->middleware(['vendorPermission:vendor-staff.show'])->only(['index', 'show']);
        $this->middleware(['vendorPermission:vendor-staff.create'])->only(['store']);
        $this->middleware(['vendorPermission:vendor-staff.update'])->only(['update', 'show', 'toggleIsActive']);
        $this->middleware(['vendorPermission:vendor-staff.destroy'])->only(['destroy']);
        $this->middleware(['vendorPermission:vendor-staff.export'])->only(['exportVendorAdmins']);
        $this->middleware(['vendorPermission:vendor-staff.import'])->only(['importVendorAdmins', 'validateImportVendorAdmins']);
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

    protected function indexFilters(Request $request): array
    {
        return array_merge(
            $request->only(['search', 'roleId', 'isActive', 'isOwner']),
            ['vendorId' => $this->vendorID]
        );
    }

    protected function indexWith(): array
    {
        return ['role'];
    }

    protected function showWith(): array
    {
        return ['role', 'profile', 'address'];
    }

    protected function createdMessage(): string
    {
        return __('vendoradmin::app.vendor.vendor_staff.created-successfully');
    }

    protected function updatedMessage(): string
    {
        return __('vendoradmin::app.vendor.vendor_staff.updated-successfully');
    }

    protected function deletedMessage(): string
    {
        return __('vendoradmin::app.vendor.vendor_staff.deleted-successfully');
    }

    protected function notFoundMessage(): string
    {
        return __('vendoradmin::app.vendor.vendor_staff.not-found');
    }

    /**
     * Verify the record belongs to the authenticated vendor. Throws a message
     * containing "not found" so the base handleNotFoundException() maps it to
     * a 404 (never 403) — cross-vendor existence cannot be enumerated.
     */
    protected function requireVendorOwnership(int $id): void
    {
        $vendorAdmin = $this->vendorAdminService->findOneById($id);

        if ((int) $vendorAdmin->vendor_id !== (int) $this->vendorID) {
            throw new \Exception(__('basemodule::app.not-found'));
        }
    }

    public function index(Request $request): JsonResponse
    {
        return $this->handleIndex($request);
    }

    public function store(StoreVendorAdminRequest $request): JsonResponse
    {
        try {
            $data = $request->validated();
            // vendor_id from auth context, never the body.
            $data['vendor_id'] = $this->vendorID;

            $this->vendorAdminService->createOne($data);

            return $this->messageResponse($this->createdMessage(), true, 201);
        } catch (\Exception $e) {
            return $this->internalServerErrorResponse($e);
        }
    }

    public function show(int $id): JsonResponse
    {
        try {
            $this->requireVendorOwnership($id);

            return $this->handleShow($id);
        } catch (\Exception $e) {
            return $this->handleNotFoundException($e);
        }
    }

    public function update(UpdateVendorAdminRequest $request, int $id): JsonResponse
    {
        try {
            $this->requireVendorOwnership($id);

            return $this->handleUpdate($request, $id);
        } catch (\Exception $e) {
            return $this->handleNotFoundException($e);
        }
    }

    public function destroy(int $id): JsonResponse
    {
        try {
            $this->requireVendorOwnership($id);

            return $this->handleDestroy($id);
        } catch (\Exception $e) {
            return $this->handleNotFoundException($e);
        }
    }

    public function toggleIsActive(int $id): JsonResponse
    {
        try {
            $this->requireVendorOwnership($id);
            $this->vendorAdminService->toggleIsActive($id);

            return $this->messageResponse(
                __('vendoradmin::app.vendor.vendor_staff.deactivated-successfully'),
                true,
                200
            );
        } catch (\Exception $e) {
            return $this->handleNotFoundException($e);
        }
    }

    public function exportVendorAdmins(): JsonResponse|BinaryFileResponse
    {
        return $this->handleExport(1000);
    }

    protected function exportFilters(Request $request): array
    {
        return array_merge($request->all(), ['vendorId' => $this->vendorID]);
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
}
