<?php

namespace Modules\Driver\App\Http\Controllers\Driver\Auth;

use App\Http\Controllers\Controller;
use App\Traits\ApiResponseTrait;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Modules\Driver\App\Contracts\DriverServiceInterface;
use Modules\Driver\App\Http\Requests\Driver\Auth\ResetPasswordRequest;
use Modules\Driver\App\Traits\OtpTrait;

class ResetPasswordController extends Controller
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
    }

    public function reset(ResetPasswordRequest $request)
    {
        $result = $this->driverService->resetPassword($request);

        return $this->respondFromServiceResult($result);
    }

    public function verify(Request $request)
    {
        $data = $request->only(['identity', 'code', 'phone']);
        $result = $this->driverService->verifyOtp($data);

        return $this->respondFromServiceResult($result);
    }

    private function respondFromServiceResult(array $result)
    {
        if ($result['success']) {
            return $this->successResponse($result['data'], $result['message'], $result['status']);
        }

        return $this->errorResponse($result['data'], $result['message'], $result['status']);
    }
}
