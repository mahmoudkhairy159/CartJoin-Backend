<?php

declare(strict_types=1);

namespace Modules\Auth\App\Http\Controllers\User;

use App\Http\Controllers\Controller;
use App\Traits\ApiResponseTrait;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Auth;
use Modules\Auth\App\Http\Requests\User\ConfirmPhoneChangeRequest;
use Modules\Auth\App\Http\Requests\User\RequestPhoneChangeOtpRequest;

class PhoneChangeController extends Controller
{
    use ApiResponseTrait;

    protected string $guard = 'user-api';

    public function __construct()
    {
        Auth::setDefaultDriver($this->guard);
        $this->middleware('auth:' . $this->guard);
    }

    public function requestOtp(RequestPhoneChangeOtpRequest $request): JsonResponse
    {
        return $this->errorResponse([], __('auth::app.user.phone_change.disabled'), 404);
    }

    public function confirm(ConfirmPhoneChangeRequest $request): JsonResponse
    {
        return $this->errorResponse([], __('auth::app.user.phone_change.disabled'), 404);
    }
}
