<?php

declare(strict_types=1);

namespace Modules\VendorAdmin\App\Http\Middleware;

use Closure;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Support\Facades\Auth;

class CheckPermission
{
    /**
     * Handle an incoming request.
     *
     * The authenticated vendor admin's permissions are resolved from the
     * vendor-api guard and its VendorRole. Mirrors the Admin/TenantAdmin
     * permission middleware but against the vendor portal guard.
     */
    public function handle($request, Closure $next, ...$permissions)
    {
        $vendorAdmin = Auth::guard('vendor-api')->user();
        foreach ($permissions as $permission) {
            if (! $vendorAdmin || ! $vendorAdmin->hasPermission($permission)) {
                // REQ-031-004 / REQ-031-009: an authenticated-but-unauthorized
                // vendor admin gets HTTP 403 Forbidden (not 401 Unauthorized —
                // that is `auth:vendor-api`'s job for the unauthenticated
                // case), so the HTTP status and the body's `statusCode` field
                // agree per the response-envelope contract (mirrors Modules/
                // Admin 025 and Modules/TenantAdmin 028).
                throw new HttpResponseException(response()->json([
                    'message' => __('basemodule::app.unauthorized'),
                    'success' => false,
                    'statusCode' => 403,
                ], 403));
            }
        }

        return $next($request);
    }
}
