<?php

namespace Modules\User\App\Http\Controllers\User\Auth;

use App\Http\Controllers\Controller;
use App\Traits\ApiResponseTrait;
use Exception;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Modules\User\App\Http\Requests\User\Auth\ChangePasswordRequest;
use Modules\User\App\Repositories\UserRepository;

class ChangePasswordController extends Controller
{
    use ApiResponseTrait;

    protected $userRepository;

    protected $_config;

    protected $guard;

    public function __construct(UserRepository $userRepository)
    {
        $this->guard = 'user-api';
        Auth::setDefaultDriver($this->guard);
        $this->_config = request('_config');
        $this->userRepository = $userRepository;
        $this->middleware('auth:'.$this->guard);
    }

    public function changePassword(ChangePasswordRequest $request)
    {
        try {
            $user = auth($this->guard)->user();

            $validatedData = $request->validated();

            if (! Hash::check($validatedData['old_password'], $user->password)) {
                return $this->errorResponse(
                    [],
                    __('user::app.auth.password.invalid_old_password'),
                    422
                );
            }

            $this->userRepository->updatePassword($user, $validatedData['password']);

            return $this->successResponse(
                [],
                __('user::app.auth.password.updated_successfully'),
                200
            );
        } catch (Exception $e) {
            return $this->errorResponse(
                [$e->getMessage()],
                __('basemodule::app.something-went-wrong'),
                500
            );
        }
    }
}
