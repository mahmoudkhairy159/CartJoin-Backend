<?php

declare(strict_types=1);

namespace Modules\VendorAdmin\App\Http\Controllers\Admin;

use App\Support\AdminDropdown;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Modules\BaseModule\App\Http\Controllers\BaseController;
use Modules\VendorAdmin\App\Contracts\VendorRoleServiceInterface;
use Modules\VendorAdmin\App\Exceptions\VendorAdminPrivilegeDeniedException;
use Modules\VendorAdmin\App\Http\Requests\Admin\VendorRole\StoreVendorRoleRequest;
use Modules\VendorAdmin\App\Http\Requests\Admin\VendorRole\UpdateVendorRoleRequest;
use Modules\VendorAdmin\App\resources\Admin\VendorRole\VendorRoleCollection;
use Modules\VendorAdmin\App\resources\Admin\VendorRole\VendorRoleResource;

class VendorRoleController extends BaseController
{
    protected string $guard;

    protected array $_config;

    public function __construct(
        protected VendorRoleServiceInterface $vendorRoleService
    ) {
        $this->guard = 'admin-api';

        Auth::setDefaultDriver($this->guard);
        $this->_config = request('_config') ?? [];

        $this->middleware('auth:'.$this->guard);
        $this->middleware(['permission:vendor-roles.show'])->only(['index', 'show', 'getAllWithoutPagination']);
        $this->middleware(['permission:vendor-roles.create'])->only(['store']);
        $this->middleware(['permission:vendor-roles.update'])->only(['update']);
        $this->middleware(['permission:vendor-roles.destroy'])->only(['destroy']);
    }

    protected function getService(): VendorRoleServiceInterface
    {
        return $this->vendorRoleService;
    }

    protected function resourceClass(): string
    {
        return VendorRoleResource::class;
    }

    protected function collectionClass(): string
    {
        return VendorRoleCollection::class;
    }

    protected function indexFilters(Request $request): array
    {
        return $request->only(['search', 'permissionType', 'vendorId', 'dateRange']);
    }

    protected function indexWith(): array
    {
        // Vendor roles are vendor-scoped (no tenant_id) — override BaseController's
        // default ['tenant'] eager-load which does not exist on VendorRole.
        return ['vendor.translations', 'translations'];
    }

    protected function indexWithCount(): array
    {
        return ['vendorAdmins'];
    }

    protected function showWith(): array
    {
        return ['vendor.translations', 'translations'];
    }

    protected function showWithCount(): array
    {
        return ['vendorAdmins'];
    }

    protected function createdMessage(): string
    {
        return __('vendoradmin::app.admin.vendor_roles.created-successfully');
    }

    protected function updatedMessage(): string
    {
        return __('vendoradmin::app.admin.vendor_roles.updated-successfully');
    }

    protected function deletedMessage(): string
    {
        return __('vendoradmin::app.admin.vendor_roles.deleted-successfully');
    }

    protected function notFoundMessage(): string
    {
        return __('basemodule::app.not-found');
    }

    public function index(Request $request): JsonResponse
    {
        return $this->handleIndex($request);
    }

    public function getAllWithoutPagination(): JsonResponse
    {
        try {
            $filters = request()->only(['search', 'permissionType', 'vendorId']);
            $data = $this->vendorRoleService->getAll($filters, ['vendor.translations', 'translations'],
                perPage: AdminDropdown::perPageFromRequest(), withCount: ['vendorAdmins']);

            return $this->successResponse(VendorRoleResource::collection($data));
        } catch (\Exception $e) {
            return $this->internalServerErrorResponse($e);
        }
    }

    public function store(StoreVendorRoleRequest $request): JsonResponse
    {
        return $this->handleStore($request);
    }

    public function show(int $id): JsonResponse
    {
        return $this->handleShow($id);
    }

    public function update(UpdateVendorRoleRequest $request, int $id): JsonResponse
    {
        return $this->handleUpdate($request, $id);
    }

    public function destroy(int $id): JsonResponse
    {
        return $this->handleDestroy($id);
    }

    protected function internalServerErrorResponse(\Exception $e): JsonResponse
    {
        if ($e instanceof VendorAdminPrivilegeDeniedException
            || $e->getMessage() === __('vendoradmin::app.vendor.vendor_roles.cannot-delete-assigned-role')) {
            return $this->errorResponse([], $e->getMessage(), 422);
        }

        return parent::internalServerErrorResponse($e);
    }
}
