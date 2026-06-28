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

    public function forgot(VendorForgotPasswordRequest $request): JsonResponse
    {
        try {
            $email = $request->validated()['email'];

            if ($this->passwordResetService->hasActiveOtpByEmail($email)) {
                return $this->errorResponse([], __('auth::app.vendor.otp.already_sent_otp_code'), 400);
            }

            $this->passwordResetService->sendForgotPasswordOtp($email);

            return $this->successResponse([], __('auth::app.vendor.forgotPassword.otp_code_email_sent_successfully'));
        } catch (Exception $e) {
            return $e->getCode() === 404
                ? $this->errorResponse([], __('auth::app.vendor.forgotPassword.not_found'), 404)
                : $this->errorResponse([], __('basemodule::app.something-went-wrong'), 500);
        }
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
            return match ($e->getCode()) {
                404 => $this->errorResponse([], __('auth::app.vendor.forgotPassword.not_found'), 404),
                400 => $this->errorResponse([], __('auth::app.vendor.otp.cant_resend_otp_code'), 400),
                default => $this->errorResponse([], __('basemodule::app.something-went-wrong'), 500),
            };
        }
    }
}
