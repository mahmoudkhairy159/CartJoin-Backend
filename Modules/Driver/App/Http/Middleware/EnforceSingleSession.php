<?php

namespace Modules\Driver\App\Http\Middleware;

use Closure;
use Illuminate\Support\Facades\Auth;
use Modules\Driver\App\Models\DriverSession;
use PHPOpenSourceSaver\JWTAuth\Facades\JWTAuth;

class EnforceSingleSession
{
    public function handle($request, Closure $next)
    {
        $driver = Auth::guard('driver-api')->user();

        if (! $driver) {
            return $next($request);
        }

        try {
            $payload = JWTAuth::parseToken()->getPayload();
            $tokenVersion = $payload->get('token_version');
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => __('driver::app.auth.session.invalid_token'),
                'statusCode' => 401,
            ], 401);
        }

        if ($tokenVersion === null) {
            return $next($request);
        }

        $session = DriverSession::where('driver_id', $driver->id)
            ->where('token_version', $tokenVersion)
            ->first();

        if (! $session) {
            try {
                JWTAuth::parseToken()->invalidate();
            } catch (\Exception $e) {
                // Token may already be blacklisted
            }

            return response()->json([
                'success' => false,
                'message' => __('driver::app.auth.session.expired'),
                'statusCode' => 401,
            ], 401);
        }

        $session->update([
            'last_used_at' => now(),
            'ip_address' => $request->ip(),
        ]);

        return $next($request);
    }
}
