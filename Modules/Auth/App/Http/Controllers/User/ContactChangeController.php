<?php

declare(strict_types=1);

namespace Modules\Auth\App\Http\Controllers\User;

use App\Http\Controllers\Controller;
use App\Traits\ApiResponseTrait;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Auth;
use Modules\Auth\App\Contracts\User\CustomerRegistrationServiceInterface;
use Modules\Auth\App\Enums\OtpPurpose;
use Modules\Auth\App\Http\Requests\User\ConfirmPhoneChangeRequest;
use Modules\Auth\App\Http\Requests\User\RequestEmailChangeOtpRequest;
use Modules\Auth\App\Http\Requests\User\RequestPhoneChangeOtpRequest;

class ContactChangeController extends Controller
{
    use ApiResponseTrait;

    protected string $guard = 'user-api';

    public function __construct(private readonly CustomerRegistrationServiceInterface $customers)
    {
        Auth::setDefaultDriver($this->guard);
        $this->middleware('auth:'.$this->guard);
    }

    public function requestOtp(RequestPhoneChangeOtpRequest $request): JsonResponse
    {
        return $this->requestChange($request, OtpPurpose::PhoneChange);
    }

    public function confirm(ConfirmPhoneChangeRequest $request): JsonResponse
    {
        return $this->confirmChange($request, OtpPurpose::PhoneChange);
    }

    public function requestEmailOtp(RequestEmailChangeOtpRequest $request): JsonResponse
    {
        return $this->requestChange($request, OtpPurpose::EmailChange);
    }

    public function confirmEmail(ConfirmPhoneChangeRequest $request): JsonResponse
    {
        return $this->confirmChange($request, OtpPurpose::EmailChange);
    }

    private function requestChange(RequestPhoneChangeOtpRequest|RequestEmailChangeOtpRequest $request, OtpPurpose $purpose): JsonResponse
    {
        $user = Auth::guard($this->guard)->user();

        return $this->successResponse($this->customers->requestContactChange(
            (int) $user->id, (int) $user->token_version, $request->validated(), (string) $request->ip(), app()->getLocale(), $purpose,
        ), __('auth::customer.contact_change_requested'), 202);
    }

    private function confirmChange(ConfirmPhoneChangeRequest $request, OtpPurpose $purpose): JsonResponse
    {
        $user = Auth::guard($this->guard)->user();
        $this->customers->confirmContactChange((int) $user->id, (int) $user->token_version, $request->validated(), $purpose);

        return $this->messageResponse(__('auth::customer.contact_changed'), true, 200);
    }
}
