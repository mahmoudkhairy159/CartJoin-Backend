<?php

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
            if (! $tenantAdmin->hasPermission($permission)) {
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
