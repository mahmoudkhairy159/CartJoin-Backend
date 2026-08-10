<?php

declare(strict_types=1);

namespace Modules\Settings\App\Http\Controllers\Vendor;

use App\Contracts\Tenancy\TenantContextInterface;
use App\Http\Controllers\Controller;
use App\Traits\ApiResponseTrait;
use Exception;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Auth;
use Modules\Settings\App\Contracts\VendorTenantSettingServiceInterface;
use Modules\Settings\App\resources\Vendor\Settings\VendorTenantContextResource;

/**
 * Vendor portal — READ-ONLY commercial terms for the active workspace
 * (REQ-032-004).
 *
 * Dual-scoped: `vendor_id` from the JWT AND `tenant_id` from the `X-Tenant-ID`
 * header, already validated as an APPROVED `tenant_vendors` row by
 * Modules\Vendor's ResolveVendorTenantMiddleware, which this module's
 * RouteServiceProvider mounts on the whole vendor-api group (reused, not
 * reimplemented — spec 032 research.md). A missing/invalid/non-approved
 * workspace is 404'd by that middleware before this controller runs.
 *
 * There is no update action, and no `settings.manage` key in
 * config/vendor_acl.php — vendors read terms, they never write them.
 */
class SettingController extends Controller
{
    use ApiResponseTrait;

    protected string $guard;

    public function __construct(
        protected VendorTenantSettingServiceInterface $vendorTenantSettingService
    ) {
        $this->guard = 'vendor-api';
        Auth::setDefaultDriver($this->guard);

        $this->middleware('auth:'.$this->guard);
        $this->middleware(['vendorPermission:settings.show'])->only(['tenantContext']);
    }

    /**
     * Resolved lazily per action — see the note in
     * Modules\Vendor's VendorPayoutAccountController: a value read in
     * __construct() would always be null.
     */
    protected function tenantId(): ?int
    {
        return app(TenantContextInterface::class)->id();
    }

    protected function vendorId(): ?int
    {
        $vendorId = Auth::guard($this->guard)->user()?->vendor_id;

        return $vendorId === null ? null : (int) $vendorId;
    }

    public function tenantContext(): JsonResponse
    {
        try {
            $vendorId = $this->vendorId();
            $tenantId = $this->tenantId();

            if ($vendorId === null || $tenantId === null) {
                return $this->errorResponse([], __('basemodule::app.not-found'), 404);
            }

            $terms = $this->vendorTenantSettingService->termsFor($vendorId, $tenantId);

            if ($terms === null) {
                // 404, never 403 — anti-enumeration parity with the middleware.
                return $this->errorResponse([], __('basemodule::app.not-found'), 404);
            }

            return $this->successResponse(new VendorTenantContextResource($terms));
        } catch (Exception $e) {
            return $this->errorResponse(
                [$e->getMessage()],
                __('basemodule::app.something-went-wrong'),
                500
            );
        }
    }
}
