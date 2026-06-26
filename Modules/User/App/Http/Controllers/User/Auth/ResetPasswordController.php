<?php

namespace Modules\User\App\Http\Controllers\User\Auth;

use App\Http\Controllers\Controller;
use App\Traits\ApiResponseTrait;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Modules\User\App\Contracts\UserServiceInterface;
use Modules\User\App\Http\Requests\User\Auth\ResetPasswordRequest;
use Modules\Auth\App\Traits\OtpTrait;

class ResetPasswordController extends Controller
{
    use ApiResponseTrait, OtpTrait;

    protected $userService;

    protected $_config;

    protected $guard;

    public function __construct(UserServiceInterface $userService)
    {
        $this->guard = 'user-api';
        Auth::setDefaultDriver($this->guard);
        $this->_config = request('_config');
        $this->userService = $userService;
    }

    public function reset(ResetPasswordRequest $request)
    {
        $result = $this->userService->resetPassword($request);
        if ($result['success']) {
            return $this->successResponse(
                $result['data'],
                $result['message'],
                $result['status']
            );
        } else {
            return $this->errorResponse(
                $result['data'],
                $result['message'],
                $result['status']
            );
        }
    }

    public function verify(Request $request)
    {
        $data = $request->only(['identity', 'code', 'phone']);
        $result = $this->userService->verifyOtp($data);
        if ($result['success']) {
            return $this->successResponse(
                $result['data'],
                $result['message'],
                $result['status']
            );
        } else {
            return $this->errorResponse(
                $result['data'],
                $result['message'],
                $result['status']
            );
        }
    }
}
