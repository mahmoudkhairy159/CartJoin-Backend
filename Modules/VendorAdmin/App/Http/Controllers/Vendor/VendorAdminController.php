<?php

declare(strict_types=1);

namespace Modules\VendorAdmin\App\Http\Controllers\Vendor;

use App\Contracts\Tenancy\TenantContextInterface;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Modules\BaseModule\App\Http\Controllers\BaseController;
use Modules\BaseModule\App\Http\Requests\Vendor\VendorResourceIndexRequest;
use Modules\VendorAdmin\App\Contracts\VendorAdminServiceInterface;
use Modules\VendorAdmin\App\Exceptions\VendorAdminPrivilegeDeniedException;
use Modules\VendorAdmin\App\Http\Requests\Admin\VendorAdmin\ImportVendorAdminsRequest;
use Modules\VendorAdmin\App\Http\Requests\Vendor\VendorAdmin\ExportVendorAdminsRequest;
use Modules\VendorAdmin\App\Http\Requests\Vendor\VendorAdmin\StoreVendorAdminRequest;
use Modules\VendorAdmin\App\Http\Requests\Vendor\VendorAdmin\UpdateVendorAdminRequest;
use Modules\VendorAdmin\App\Models\VendorAdmin;
use Modules\VendorAdmin\App\resources\Vendor\VendorAdmin\VendorAdminCollection;
use Modules\VendorAdmin\App\resources\Vendor\VendorAdmin\VendorAdminResource;
use Modules\VendorAdmin\App\Services\VendorStaffExportService;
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
        $this->middleware(['vendorPermission:vendor-staff.update'])->only(['update', 'toggleIsActive', 'transferOwnership']);
        $this->middleware(['vendorPermission:vendor-staff.destroy'])->only(['destroy']);
        $this->middleware(['vendorPermission:vendor-staff.export'])->only(['exportVendorAdmins', 'exportStatus', 'downloadExport']);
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

    public const INDEX_FILTERS = ['search', 'roleId', 'isActive', 'isOwner'];

    protected function indexFilters(Request $request): array
    {
        return array_merge(
            parent::indexFilters($request),
            ['vendorId' => $this->vendorID]
        );
    }

    protected function indexWith(): array
    {
        return ['role.translations'];
    }

    protected function showWith(): array
    {
        return ['role.translations', 'profile', 'address'];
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

    /**
     * The authenticated vendor admin, passed to the service as the SEC-001
     * grant-ceiling/owner-protection policy actor.
     */
    protected function actor(): ?VendorAdmin
    {
        return Auth::guard('vendor-api')->user();
    }

    public function index(VendorResourceIndexRequest $request): JsonResponse
    {
        return $this->handleIndex($request);
    }

    public function store(StoreVendorAdminRequest $request): JsonResponse
    {
        try {
            $data = $request->validated();
            // vendor_id from auth context, never the body.
            $data['vendor_id'] = $this->vendorID;

            $this->vendorAdminService->createOne($data, $this->actor());

            return $this->messageResponse($this->createdMessage(), true, 201);
        } catch (VendorAdminPrivilegeDeniedException $e) {
            return $this->errorResponse([], $e->getMessage(), 403);
        } catch (\Exception $e) {
            return $this->internalServerErrorResponse($e);
        }
    }

    public function show(int $id): JsonResponse
    {
        try {
            $this->requireVendorOwnership($id);

            // Role permissions ride the staff show payload (the resource's
            // includeRolePermissions branch — VendorRoleResource instead of
            // the base embed) so the staff detail screen can render the
            // role's grant without a second vendor-roles round-trip. The
            // permissions are this vendor's own ACL configuration, not
            // cross-vendor data.
            $data = $this->vendorAdminService->findOneById($id, $this->showWith());

            return $this->successResponse(
                new VendorAdminResource($data, includeRolePermissions: true),
            );
        } catch (\Exception $e) {
            return $this->handleNotFoundException($e);
        }
    }

    public function update(UpdateVendorAdminRequest $request, int $id): JsonResponse
    {
        try {
            $this->requireVendorOwnership($id);
            $this->vendorAdminService->updateOne($request->validated(), $id, $this->actor());

            return $this->messageResponse($this->updatedMessage(), true, 200);
        } catch (VendorAdminPrivilegeDeniedException $e) {
            return $this->errorResponse([], $e->getMessage(), 403);
        } catch (\Exception $e) {
            return $this->handleNotFoundException($e);
        }
    }

    public function destroy(int $id): JsonResponse
    {
        try {
            $this->requireVendorOwnership($id);
            $this->vendorAdminService->deleteOne($id, $this->actor());

            return $this->messageResponse($this->deletedMessage(), true, 200);
        } catch (VendorAdminPrivilegeDeniedException $e) {
            return $this->errorResponse([], $e->getMessage(), 403);
        } catch (\Exception $e) {
            return $this->handleNotFoundException($e);
        }
    }

    public function toggleIsActive(int $id): JsonResponse
    {
        try {
            $this->requireVendorOwnership($id);
            $this->vendorAdminService->toggleIsActive($id, $this->actor());

            return $this->messageResponse(
                __('vendoradmin::app.vendor.vendor_staff.deactivated-successfully'),
                true,
                200
            );
        } catch (VendorAdminPrivilegeDeniedException $e) {
            return $this->errorResponse([], $e->getMessage(), 403);
        } catch (\Exception $e) {
            return $this->handleNotFoundException($e);
        }
    }

    public function transferOwnership(Request $request, int $id): JsonResponse
    {
        try {
            $tenantId = app(TenantContextInterface::class)->id() ?? (int) $request->attributes->get('vendor.tenant_id');
            $this->vendorAdminService->transferOwnership($this->actor(), $id, $tenantId);

            return $this->messageResponse(__('vendoradmin::app.vendor.vendor_staff.ownership-transferred'), true);
        } catch (VendorAdminPrivilegeDeniedException $e) {
            return $this->errorResponse([], $e->getMessage(), 403);
        } catch (\Exception $e) {
            return $this->handleNotFoundException($e);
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

    public function importVendorAdmins(ImportVendorAdminsRequest $request): JsonResponse
    {
        try {
            // TENANCY-001: vendor_id from auth context, never the body or file.
            $result = $this->vendorAdminService->import(
                $request->getFile(),
                $request->getChunkSize(),
                $this->vendorID,
                $request->getOverride(),
                $this->actor()?->id,
                app(TenantContextInterface::class)->id() ?? $request->attributes->get('vendor.tenant_id'),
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
                $this->vendorID,
                $request->getOverride(),
                $this->actor()?->id,
                app(TenantContextInterface::class)->id() ?? $request->attributes->get('vendor.tenant_id'),
            );

            return $this->handleImportResult($result);
        } catch (\Exception $e) {
            return $this->internalServerErrorResponse($e);
        }
    }
}
