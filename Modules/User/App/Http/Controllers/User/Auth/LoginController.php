<?php

namespace Modules\User\App\Http\Controllers\User\Auth;

use App\Http\Controllers\Controller;
use App\Traits\ApiResponseTrait;
use Exception;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Auth;
use Modules\User\App\Contracts\UserServiceInterface;
use Modules\User\App\Http\Requests\User\Auth\LoginRequest;
use Modules\User\App\Traits\OtpTrait;

class LoginController extends Controller
{
    use ApiResponseTrait, OtpTrait;

    protected $userService;

    protected $_config;

    protected $guard;

    public function __construct(UserServiceInterface $userService)
    {
        $this->guard = 'user-api';

        // Tell JWT middleware to parse the token from Authorization header
        request()->merge(['token' => 'true']);

        Auth::setDefaultDriver($this->guard);
        $this->_config = request('_config');
        $this->userService = $userService;
        $this->middleware('auth:'.$this->guard)->only(['refresh']);
    }

    public function login(LoginRequest $request)
    {

        $credentials = $request->only(['identity', 'password']);
        $result = $this->userService->login($credentials);
        if ($result['success']) {

            return $this->successResponse(
                $result['data'],
                $result['message'],
                $result['status']
            );
        } else {
            // Handle authentication failures with proper validation error response
            if ($result['status'] == 401) {
                return $this->errorResponse(
                    [
                        'email' => [__('user::app.auth.validation.invalid_credentials')],
                    ],
                    __('user::app.auth.validation.validation_error'),
                    422
                );
            }

            // Handle account blocked/inactive errors
            if ($result['status'] == 400) {
                return $this->errorResponse(
                    [],
                    $result['message'],
                    400
                );
            }

            // Handle other errors
            return $this->errorResponse(
                $result['data'],
                $result['message'],
                $result['status']
            );
        }
    }

    /**
     * Refresh a token.
     *
     * @return JsonResponse
     */
    public function refresh()
    {
        try {

            $data = [
                'token' => Auth::refresh(),
                'expires_in_minutes' => Auth::factory()->getTTL(),
            ];

            return $this->successResponse(
                $data,
                __('user::app.auth.token.refresh_success'),
                201
            );
        } catch (Exception $e) {
            return $this->errorResponse(
                [],
                __('user::app.auth.token.refresh_failed'),
                500
            );
        }
    }
}
