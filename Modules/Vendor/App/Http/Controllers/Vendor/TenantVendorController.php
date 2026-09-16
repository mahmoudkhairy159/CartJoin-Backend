<?php

declare(strict_types=1);

namespace Modules\Vendor\App\Http\Controllers\Vendor;

use App\Http\Controllers\Controller;
use App\Traits\ApiResponseTrait;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Auth;
use Modules\Vendor\App\Contracts\TenantVendorServiceInterface;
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

    protected ?int $vendorID;

    public function __construct(
        protected TenantVendorServiceInterface $tenantVendorService
    ) {
        $this->guard = 'vendor-api';

        Auth::setDefaultDriver($this->guard);
        $this->vendorID = Auth::guard('vendor-api')->user()?->vendor_id;

        $this->middleware('auth:'.$this->guard);
    }

    /**
     * List the acting vendor's approved tenant workspaces.
     */
    public function index(): JsonResponse
    {
        try {
            $workspaces = $this->tenantVendorService->listApprovedByVendorId(
                $this->vendorID,
                with: ['tenant']
            );

            return $this->successResponse(TenantVendorWorkspaceResource::collection($workspaces));
        } catch (\Exception $e) {
            return $this->errorResponse(
                [$e->getMessage()],
                __('basemodule::app.something-went-wrong'),
                500
            );
        }
    }
}
