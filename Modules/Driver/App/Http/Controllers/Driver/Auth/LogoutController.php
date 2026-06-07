<?php

namespace Modules\Driver\App\Http\Controllers\Driver\Auth;

use App\Http\Controllers\Controller;
use App\Traits\ApiResponseTrait;
use Exception;
use Illuminate\Support\Facades\Auth;
use Modules\Driver\App\Models\DriverSession;
use PHPOpenSourceSaver\JWTAuth\Facades\JWTAuth;

class LogoutController extends Controller
{
    use ApiResponseTrait;

    protected $_config;

    protected $guard;

    public function __construct()
    {
        $this->guard = 'driver-api';
        Auth::setDefaultDriver($this->guard);
        $this->_config = request('_config');
        $this->middleware('auth:'.$this->guard)->only(['refresh', 'logout']);
    }

    public function logout()
    {
        try {
            $payload = JWTAuth::parseToken()->getPayload();
            $tokenVersion = $payload->get('token_version');
            $driverId = auth()->guard($this->guard)->id();

            if ($tokenVersion !== null) {
                DriverSession::where('driver_id', $driverId)
                    ->where('token_version', $tokenVersion)
                    ->delete();
            }

            auth()->guard($this->guard)->logout();

            return $this->messageResponse(
                __('driver::app.auth.logout.logout_successfully'),
                true,
                200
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
