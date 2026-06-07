<?php

namespace Modules\Tenant\App\Http\Middleware;

use Closure;
use Illuminate\Support\Facades\Auth;
use Illuminate\Http\Exceptions\HttpResponseException;

class CheckPermission
{
    /**
     * Handle an incoming request.
     */
    public function handle($request, Closure $next, ...$permissions)
    {
        $tenantAdmin = Auth::guard('tenant-api')->user();
        foreach ($permissions as $permission) {
            if (!$tenantAdmin->hasPermission($permission)) {
                throw new HttpResponseException(response()->json([
                    'message' => __('app.unauthorized'),
                    'success' => false,
                    'statusCode' => 403
                ], 401));
            }
        }


        return $next($request);
    }
}
