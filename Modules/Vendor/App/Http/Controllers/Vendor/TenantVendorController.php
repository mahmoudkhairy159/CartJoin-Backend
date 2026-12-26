<?php

declare(strict_types=1);

namespace Modules\Vendor\App\Http\Controllers\Vendor;

use App\Http\Controllers\Controller;
use App\Support\ApiPagination;
use App\Traits\ApiResponseTrait;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Auth;
use Modules\Vendor\App\Contracts\TenantVendorServiceInterface;
use Modules\Vendor\App\Http\Requests\Vendor\TenantVendor\ListTenantWorkspacesRequest;
use Modules\Vendor\App\resources\Vendor\TenantVendor\TenantVendorWorkspaceResource;

/**
 * Vendor portal (vendor-api guard) tenant-workspace discovery.
 *
 * Deliberately NOT mounted behind `ResolveVendorTenantMiddleware` — this is
 * the endpoint that tells the frontend which `X-Tenant-ID` value(s) it is
 * even allowed to send afterwards, so it must work with only a valid JWT
 * (same reasoning as why login/refresh/forgot-password skip that
 * middleware). See `Modules/Vendor/routes/vendor-api.php`.
 *
 * Returns only the authenticated vendor admin's own `Vendor`'s `approved`
 * `tenant_vendors` rows — pending/suspended/rejected relationships are never
 * leaked here, consistent with the anti-enumeration posture used everywhere
 * else on this guard (Constitution Principle IV).
 */
class TenantVendorController extends Controller
{
    use ApiResponseTrait;

    protected string $guard;

    public function __construct(
        protected TenantVendorServiceInterface $tenantVendorService
    ) {
        $this->guard = 'vendor-api';

        Auth::setDefaultDriver($this->guard);

        $this->middleware('auth:'.$this->guard);
    }

    /**
     * List the acting vendor's approved tenant workspaces.
     */
    public function index(ListTenantWorkspacesRequest $request): JsonResponse
    {
        try {
            $vendorId = (int) Auth::guard($this->guard)->user()->vendor_id;
            $workspaces = $this->tenantVendorService->listApprovedByVendorId(
                $vendorId,
                ApiPagination::limit($request->validated('per_page')),
            );
            $selectedId = (int) $request->validated('selected_tenant_id', 0);
            $selected = $selectedId > 0
                ? ($workspaces->getCollection()->firstWhere('tenant_id', $selectedId)
                    ?? $this->tenantVendorService->findApprovedWorkspace($vendorId, $selectedId))
                : null;

            return $this->successResponse([
                'data' => TenantVendorWorkspaceResource::collection($workspaces->getCollection()),
                'pagination' => ApiPagination::metadata($workspaces),
                'selected_workspace' => $selected === null ? null : new TenantVendorWorkspaceResource($selected),
            ]);
        } catch (\Exception $e) {
            report($e);

            return $this->errorResponse([], __('basemodule::app.something-went-wrong'), 500);
        }
    }
}
