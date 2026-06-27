<?php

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
            if (! $vendorAdmin->hasPermission($permission)) {
                throw new HttpResponseException(response()->json([
                    'message' => __('basemodule::app.unauthorized'),
                    'success' => false,
                    'statusCode' => 403,
                ], 401));
            }
        }

        return $next($request);
    }
}
