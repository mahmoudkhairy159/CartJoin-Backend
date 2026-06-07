<?php

namespace Modules\Driver\App\Http\Controllers\Driver\Auth;

use App\Http\Controllers\Controller;
use App\Traits\ApiResponseTrait;
use Exception;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Modules\Driver\App\Http\Requests\Driver\Auth\ChangePasswordRequest;
use Modules\Driver\App\Repositories\DriverRepository;

class ChangePasswordController extends Controller
{
    use ApiResponseTrait;

    protected $driverRepository;

    protected $_config;

    protected $guard;

    public function __construct(DriverRepository $driverRepository)
    {
        $this->guard = 'driver-api';
        Auth::setDefaultDriver($this->guard);
        $this->_config = request('_config');
        $this->driverRepository = $driverRepository;
        $this->middleware('auth:'.$this->guard);
    }

    public function changePassword(ChangePasswordRequest $request)
    {
        try {
            $driver = auth($this->guard)->user();

            $validatedData = $request->validated();

            if (! Hash::check($validatedData['old_password'], $driver->password)) {
                return $this->errorResponse(
                    [],
                    __('driver::app.auth.password.invalid_old_password'),
                    422
                );
            }

            $this->driverRepository->updatePassword($driver, $validatedData['password']);

            return $this->successResponse(
                [],
                __('driver::app.auth.password.updated_successfully'),
                200
            );
        } catch (Exception $e) {
            return $this->errorResponse(
                [$e->getMessage()],
                __('app.something-went-wrong'),
                500
            );
        }
    }
}
