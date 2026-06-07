<?php

namespace Modules\Driver\App\Http\Controllers\Driver\Auth;

use App\Http\Controllers\Controller;
use App\Traits\ApiResponseTrait;
use Illuminate\Support\Facades\Auth;
use Modules\Driver\App\Contracts\DriverServiceInterface;
use Modules\Driver\App\Http\Requests\Driver\Auth\ConfirmPhoneChangeRequest;
use Modules\Driver\App\Http\Requests\Driver\Auth\RequestPhoneChangeOtpRequest;

class PhoneChangeController extends Controller
{
    use ApiResponseTrait;

    protected string $guard;

    public function __construct(protected DriverServiceInterface $driverService)
    {
        $this->guard = 'driver-api';
        request()->merge(['token' => 'true']);
        Auth::setDefaultDriver($this->guard);
        $this->middleware('auth:'.$this->guard);
    }

    public function requestOtp(RequestPhoneChangeOtpRequest $request)
    {
        return $this->errorResponse([], __('driver::app.auth.phone_change.disabled'), 404);
    }

    public function confirm(ConfirmPhoneChangeRequest $request)
    {
        return $this->errorResponse([], __('driver::app.auth.phone_change.disabled'), 404);
    }
}
