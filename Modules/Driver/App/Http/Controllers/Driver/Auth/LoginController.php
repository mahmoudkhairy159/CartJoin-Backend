<?php

namespace Modules\Driver\App\Http\Controllers\Driver\Auth;

use App\Http\Controllers\Controller;
use App\Traits\ApiResponseTrait;
use Exception;
use Illuminate\Support\Facades\Auth;
use Modules\Driver\App\Contracts\DriverServiceInterface;
use Modules\Driver\App\Http\Requests\Driver\Auth\LoginRequest;
use Modules\Driver\App\Models\DriverSession;
use Modules\Driver\App\Traits\OtpTrait;
use PHPOpenSourceSaver\JWTAuth\Facades\JWTAuth;

class LoginController extends Controller
{
    use ApiResponseTrait, OtpTrait;

    protected $driverService;

    protected $_config;

    protected $guard;

    public function __construct(DriverServiceInterface $driverService)
    {
        $this->guard = 'driver-api';
        Auth::setDefaultDriver($this->guard);
        $this->_config = request('_config');
        $this->driverService = $driverService;
        $this->middleware('auth:'.$this->guard)->only(['refresh', 'deleteAccount']);
    }

    public function login(LoginRequest $request)
    {
        $credentials = $request->only(['identity', 'password']);
        $result = $this->driverService->login($credentials);
        $statusCode = $this->normalizeStatusCode($result['status'] ?? null);

        if ($result['success']) {
            return $this->successResponse(
                $result['data'],
                $result['message'],
                $statusCode
            );
        } else {
            return $this->errorResponse(
                $result['data'] ?? [],
                $result['message'] ?? __('app.something-went-wrong'),
                $statusCode
            );
        }
    }

    /**
     * Ensure the response status code is always a valid integer.
     */
    private function normalizeStatusCode($statusCode): int
    {
        return is_numeric($statusCode) ? (int) $statusCode : 500;
    }

    /**
     * Refresh a token.
     *
     * @return \Illuminate\Http\JsonResponse
     */
    public function refresh()
    {
        try {
            $payload = JWTAuth::parseToken()->getPayload();
            $tokenVersion = $payload->get('token_version');
            $driverId = Auth::id();

            if ($tokenVersion !== null) {
                $session = DriverSession::where('driver_id', $driverId)
                    ->where('token_version', $tokenVersion)
                    ->first();

                if (! $session) {
                    return $this->errorResponse(
                        [],
                        __('driver::app.auth.session.expired'),
                        401
                    );
                }

                $session->update(['last_used_at' => now()]);
            }

            $data = [
                'token' => Auth::refresh(),
                'expires_in_minutes' => Auth::guard($this->guard)->factory()->getTTL(),
            ];

            return $this->successResponse(
                $data,
                __('driver::app.auth.token.refresh_success'),
                200
            );
        } catch (Exception $e) {
            return $this->errorResponse(
                [],
                __('driver::app.auth.token.refresh_failed'),
                500
            );
        }
    }

    /**
     * Delete driver account
     *
     * @return \Illuminate\Http\JsonResponse
     */
    public function deleteAccount()
    {
        try {
            $id = auth()->guard($this->guard)->id();
            $deleted = $this->driverService->deleteDriverAccount($id);
            if ($deleted) {
                auth()->guard($this->guard)->logout();

                return $this->messageResponse(
                    __('driver::app.drivers.delete-account-successfully'),
                    true,
                    200
                );
            }

            return $this->messageResponse(
                __('driver::app.drivers.delete-account-failed'),
                false,
                400
            );
        } catch (Exception $e) {
            return $this->errorResponse(
                [],
                __('app.something-went-wrong'),
                500
            );
        }
    }
}
