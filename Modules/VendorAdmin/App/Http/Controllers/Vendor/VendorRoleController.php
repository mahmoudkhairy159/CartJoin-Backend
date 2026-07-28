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
use Modules\VendorAdmin\App\resources\Vendor\VendorRole\VendorRoleCollection;
use Modules\VendorAdmin\App\resources\Vendor\VendorRole\VendorRoleResource;

/**
 * Vendor portal (vendor-api guard) read-only role listing.
 *
 * Since `specs/031-vendor-admin-audit` (REQ-031-002/003), `vendor_roles` is
 * vendor-scoped: the portal force-filters by the acting vendor's id on
 * index/listDropdown, and `show` 404s for any role owned by another vendor
 * (anti-enumeration — cross-vendor existence cannot be probed). The portal
 * surface stays read-only (no create/update/destroy) by design.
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
    }

    public function index(): JsonResponse
    {
        try {
            $perPage = (int) request()->get('per_page', config('app.pagination.per_page'));
            // Force-scope to the acting vendor (REQ-031-003): vendor_id is never
            // read from the body, only from auth context.
            $filters = array_merge(
                request()->only(['permissionType']),
                ['vendorId' => $this->vendorID]
            );
            $data = $this->vendorRoleService->getAll($filters, [], [], withCount: ['vendorAdmins'], perPage: $perPage);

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
                request()->only(['permissionType']),
                ['vendorId' => $this->vendorID]
            );
            $data = $this->vendorRoleService->getAll($filters, [], ['id'], withCount: [], perPage: $perPage);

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
            $data = $this->vendorRoleService->findOneById($id, [], [], ['vendorAdmins']);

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
