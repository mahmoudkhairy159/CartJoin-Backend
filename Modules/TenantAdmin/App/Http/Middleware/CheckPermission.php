<?php

declare(strict_types=1);

namespace Modules\TenantAdmin\App\Http\Middleware;

use Closure;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Support\Facades\Auth;

class CheckPermission
{
    /**
     * Handle an incoming request.
     */
    public function handle($request, Closure $next, ...$permissions)
    {
        $tenantAdmin = Auth::guard('tenant-api')->user();
        foreach ($permissions as $permission) {
            if (! $tenantAdmin || ! $tenantAdmin->hasPermission($permission)) {
                // REQ-028-009: an authenticated-but-unauthorized tenant admin
                // gets HTTP 403 Forbidden (not 401 Unauthorized — that is
                // `auth:tenant-api`'s job for the unauthenticated case), so the
                // HTTP status and the body's `statusCode` field agree per the
                // response-envelope contract (mirrors Modules/Admin, 025).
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
