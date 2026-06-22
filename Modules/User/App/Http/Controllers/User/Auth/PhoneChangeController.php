<?php

namespace Modules\User\App\Http\Controllers\User\Auth;

use App\Http\Controllers\Controller;
use App\Traits\ApiResponseTrait;
use Illuminate\Support\Facades\Auth;
use Modules\User\App\Contracts\UserServiceInterface;
use Modules\User\App\Http\Requests\User\Auth\ConfirmPhoneChangeRequest;
use Modules\User\App\Http\Requests\User\Auth\RequestPhoneChangeOtpRequest;

class PhoneChangeController extends Controller
{
    use ApiResponseTrait;

    protected string $guard;

    public function __construct(protected UserServiceInterface $userService)
    {
        $this->guard = 'user-api';
        request()->merge(['token' => 'true']);
        Auth::setDefaultDriver($this->guard);
        $this->middleware('auth:'.$this->guard);
    }

    public function requestOtp(RequestPhoneChangeOtpRequest $request)
    {
        return $this->errorResponse([], 'Phone change is disabled.', 404);

        $user = Auth::guard($this->guard)->user();
        $requested = $this->userService->requestPhoneChange($user, (string) $request->phone);

        if (! $requested) {
            return $this->errorResponse([], __('user::app.auth.otp.cant_send'), 400);
        }

        return $this->successResponse([], __('user::app.auth.otp.otp_sent_successfully'), 200);
    }

    public function confirm(ConfirmPhoneChangeRequest $request)
    {
        return $this->errorResponse([], 'Phone change is disabled.', 404);

        $user = Auth::guard($this->guard)->user();
        $confirmed = $this->userService->confirmPhoneChange($user, (string) $request->code);

        if (! $confirmed) {
            return $this->errorResponse([], __('user::app.auth.verification.invalid_otp'), 400);
        }

        return $this->successResponse([], __('user::app.auth.verification.verified_successfully'), 200);
    }
}
