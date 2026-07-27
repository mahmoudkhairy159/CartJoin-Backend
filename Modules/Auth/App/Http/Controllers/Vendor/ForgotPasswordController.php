<?php

declare(strict_types=1);

namespace Modules\Auth\App\Http\Controllers\Vendor;

use App\Http\Controllers\Controller;
use App\Traits\ApiResponseTrait;
use Exception;
use Illuminate\Http\JsonResponse;
use Modules\Auth\App\Contracts\Vendor\PasswordResetServiceInterface;
use Modules\Auth\App\Http\Requests\Vendor\VendorForgotPasswordRequest;
use Modules\Auth\App\Http\Requests\Vendor\VendorForgotPasswordResentCodeRequest;

class ForgotPasswordController extends Controller
{
    use ApiResponseTrait;

    public function __construct(
        protected PasswordResetServiceInterface $passwordResetService
    ) {}

    /**
     * REQ-026-002 — Account enumeration prevention.
     *
     * The same generic "OTP sent" success response is returned whether or not
     * the identity exists; the service silently no-ops for an unknown identity.
     * The already-sent 400 is keyed on OTP state, not identity lookup.
     */
    public function forgot(VendorForgotPasswordRequest $request): JsonResponse
    {
        $email = $request->validated()['email'];

        if ($this->passwordResetService->hasActiveOtpByEmail($email)) {
            return $this->errorResponse([], __('auth::app.vendor.otp.already_sent_otp_code'), 400);
        }

        $this->passwordResetService->sendForgotPasswordOtp($email);

        return $this->successResponse([], __('auth::app.vendor.forgotPassword.otp_code_email_sent_successfully'));
    }

    public function resendCode(VendorForgotPasswordResentCodeRequest $request): JsonResponse
    {
        try {
            $email = $request->validated()['email'];

            if ($this->passwordResetService->hasActiveOtpByEmail($email)) {
                return $this->errorResponse([], __('auth::app.vendor.otp.already_sent_otp_code'), 400);
            }

            $this->passwordResetService->resendOtpCode($email);

            return $this->successResponse([], __('auth::app.vendor.otp.otp_code_resend_successfully'), 201);
        } catch (Exception $e) {
            return $e->getCode() === 400
                ? $this->errorResponse([], __('auth::app.vendor.otp.cant_resend_otp_code'), 400)
                : $this->errorResponse([], __('basemodule::app.something-went-wrong'), 500);
        }
    }
}
