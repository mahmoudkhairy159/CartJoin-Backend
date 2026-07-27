<?php

declare(strict_types=1);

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
            if (! $admin || ! $admin->hasPermission($permission)) {
                // REQ-025-001: an authenticated-but-unauthorized admin gets 403
                // Forbidden (not 401 Unauthorized — that's `auth:admin-api`'s job
                // for the unauthenticated case), so the HTTP status and the body's
                // `statusCode` field agree per the response-envelope contract.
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
