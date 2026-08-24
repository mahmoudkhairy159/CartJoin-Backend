<?php

declare(strict_types=1);

namespace Modules\VendorAdmin\App\Http\Controllers\Vendor;

use App\Http\Controllers\Controller;
use App\Support\AdminDropdown;
use App\Traits\ApiResponseTrait;
use Exception;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Auth;
use Modules\VendorAdmin\App\Contracts\VendorRoleServiceInterface;
use Modules\VendorAdmin\App\Exceptions\VendorAdminPrivilegeDeniedException;
use Modules\VendorAdmin\App\Http\Requests\Vendor\VendorRole\StoreVendorRoleRequest;
use Modules\VendorAdmin\App\Http\Requests\Vendor\VendorRole\UpdateVendorRoleRequest;
use Modules\VendorAdmin\App\Models\VendorAdmin;
use Modules\VendorAdmin\App\resources\Vendor\VendorRole\VendorRoleCollection;
use Modules\VendorAdmin\App\resources\Vendor\VendorRole\VendorRoleResource;

/**
 * Vendor portal (vendor-api guard) role management.
 *
 * Since `specs/031-vendor-admin-audit` (REQ-031-002/003), `vendor_roles` is
 * vendor-scoped: every action force-filters by the acting vendor's id, and
 * `show`/`update`/`destroy` 404 for any role owned by another vendor
 * (anti-enumeration — cross-vendor existence cannot be probed).
 *
 * GAP-002: create/update/destroy were added on top of that isolation —
 * every mutation is subject to the SEC-001 grant-ceiling policy (an actor
 * can never author a role that grants a permission they do not themselves
 * hold), and a role with staff assigned to it cannot be deleted.
 */
class VendorRoleController extends Controller
{
    use ApiResponseTrait;

    protected string $guard;

    protected array $_config;

    /**
     * Authenticated vendor admin's vendor_id. Derived from the resolved auth
     * context, never the request body.
     */
    protected ?int $vendorID;

    public function __construct(
        protected VendorRoleServiceInterface $vendorRoleService
    ) {
        $this->guard = 'vendor-api';

        Auth::setDefaultDriver($this->guard);
        $this->_config = request('_config') ?? [];
        $this->vendorID = Auth::guard('vendor-api')->user()?->vendor_id;

        $this->middleware('auth:'.$this->guard);
        $this->middleware(['vendorPermission:vendor-roles.show'])->only(['index', 'listDropdown', 'show']);
        $this->middleware(['vendorPermission:vendor-roles.create'])->only(['store']);
        $this->middleware(['vendorPermission:vendor-roles.update'])->only(['update']);
        $this->middleware(['vendorPermission:vendor-roles.destroy'])->only(['destroy']);
    }

    protected function actor(): ?VendorAdmin
    {
        return Auth::guard('vendor-api')->user();
    }

    public function index(): JsonResponse
    {
        try {
            $perPage = (int) request()->get('per_page', config('app.pagination.per_page'));
            // Force-scope to the acting vendor (REQ-031-003): vendor_id is never
            // read from the body, only from auth context.
            $filters = array_merge(
                request()->only(['search', 'permissionType']),
                ['vendorId' => $this->vendorID]
            );
            $data = $this->vendorRoleService->getAll($filters, ['translations'], [], withCount: ['vendorAdmins'], perPage: $perPage);

            return $this->successResponse(new VendorRoleCollection($data));
        } catch (Exception $e) {
            return $this->errorResponse(
                [$e->getMessage()],
                __('basemodule::app.something-went-wrong'),
                500
            );
        }
    }

    public function listDropdown(): JsonResponse
    {
        try {
            $perPage = AdminDropdown::perPageFromRequestDefault(10);
            $filters = array_merge(
                request()->only(['search', 'permissionType']),
                ['vendorId' => $this->vendorID]
            );
            $data = $this->vendorRoleService->getAll($filters, ['translations'], ['id'], withCount: [], perPage: $perPage);

            return $this->successResponse(new VendorRoleCollection($data));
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
            $data = $this->vendorRoleService->findOneById($id, ['translations'], [], ['vendorAdmins']);

            // Ownership check (REQ-031-003): a role owned by another vendor is
            // reported as "not found" (404), never 403 — cross-vendor existence
            // cannot be enumerated.
            if ((int) $data->vendor_id !== (int) $this->vendorID) {
                throw new Exception(__('basemodule::app.not-found'));
            }

            return $this->successResponse(new VendorRoleResource($data));
        } catch (Exception $e) {
            return $this->handleNotFoundException($e);
        }
    }

    public function store(StoreVendorRoleRequest $request): JsonResponse
    {
        try {
            $this->vendorRoleService->createOne($request->validated(), $this->actor());

            return $this->messageResponse(__('vendoradmin::app.vendor.vendor_roles.created-successfully'), true, 201);
        } catch (VendorAdminPrivilegeDeniedException $e) {
            return $this->errorResponse([], $e->getMessage(), 403);
        } catch (Exception $e) {
            return $this->errorResponse([$e->getMessage()], __('basemodule::app.something-went-wrong'), 500);
        }
    }

    public function update(UpdateVendorRoleRequest $request, int $id): JsonResponse
    {
        try {
            $this->vendorRoleService->updateOne($request->validated(), $id, $this->actor());

            return $this->messageResponse(__('vendoradmin::app.vendor.vendor_roles.updated-successfully'), true, 200);
        } catch (VendorAdminPrivilegeDeniedException $e) {
            return $this->errorResponse([], $e->getMessage(), 403);
        } catch (Exception $e) {
            return $this->handleNotFoundException($e);
        }
    }

    public function destroy(int $id): JsonResponse
    {
        try {
            $this->vendorRoleService->deleteOne($id, $this->actor());

            return $this->messageResponse(__('vendoradmin::app.vendor.vendor_roles.deleted-successfully'), true, 200);
        } catch (VendorAdminPrivilegeDeniedException $e) {
            return $this->errorResponse([], $e->getMessage(), 403);
        } catch (Exception $e) {
            if ($e->getMessage() === __('vendoradmin::app.vendor.vendor_roles.cannot-delete-assigned-role')) {
                return $this->errorResponse([], $e->getMessage(), 422);
            }

            return $this->handleNotFoundException($e);
        }
    }

    /**
     * Map a not-found-shaped exception to a 404 response (never 403), mirroring
     * the VendorAdminController ownership pattern.
     */
    protected function handleNotFoundException(Exception $e): JsonResponse
    {
        if (str_contains(strtolower($e->getMessage()), 'not found')) {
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
