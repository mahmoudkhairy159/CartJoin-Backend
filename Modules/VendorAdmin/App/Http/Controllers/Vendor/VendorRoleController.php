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
 * Vendor roles are global (not scoped per vendor in the schema), so the
 * portal only exposes read endpoints for selecting a role when assigning staff.
 */
class VendorRoleController extends Controller
{
    use ApiResponseTrait;

    protected string $guard;

    protected array $_config;

    public function __construct(
        protected VendorRoleServiceInterface $vendorRoleService
    ) {
        $this->guard = 'vendor-api';

        Auth::setDefaultDriver($this->guard);
        $this->_config = request('_config') ?? [];

        $this->middleware('auth:'.$this->guard);
        $this->middleware(['vendorPermission:vendor-roles.show'])->only(['index', 'listDropdown', 'show']);
    }

    public function index(): JsonResponse
    {
        try {
            $perPage = (int) request()->get('per_page', config('app.pagination.per_page'));
            $filters = request()->only(['permissionType']);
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
            $filters = request()->only(['permissionType']);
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

            return $this->successResponse(new VendorRoleResource($data));
        } catch (Exception $e) {
            return $this->errorResponse(
                [$e->getMessage()],
                __('basemodule::app.something-went-wrong'),
                500
            );
        }
    }
}
