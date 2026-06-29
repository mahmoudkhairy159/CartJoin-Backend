<?php

namespace Modules\Admin\App\Http\Middleware;

use Closure;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class CheckPermission
{
    /**
     * Handle an incoming request.
     */
    public function handle($request, Closure $next, ...$permissions)
    {
        $admin = Auth::guard('admin-api')->user();
        foreach ($permissions as $permission) {
            if (! $admin->hasPermission($permission)) {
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
