<?php

declare(strict_types=1);

namespace Modules\Auth\App\Http\Controllers\Tenant;

use App\Http\Controllers\Controller;
use App\Traits\ApiResponseTrait;
use Exception;
use Illuminate\Http\JsonResponse;
use Modules\Auth\App\Contracts\Tenant\PasswordResetServiceInterface;
use Modules\Auth\App\Http\Requests\Tenant\ForgotPasswordRequest;
use Modules\Auth\App\Http\Requests\Tenant\ForgotPasswordResentCodeRequest;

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
     */
    public function forgot(ForgotPasswordRequest $request): JsonResponse
    {
        $this->passwordResetService->sendForgotPasswordOtp($request->validated()['email']);

        return $this->successResponse([], __('auth::app.tenant.forgotPassword.otp_code_email_sent_successfully'));
    }

    public function resendCode(ForgotPasswordResentCodeRequest $request): JsonResponse
    {
        try {
            $this->passwordResetService->resendOtpCode($request->validated()['email']);

            return $this->successResponse([], __('auth::app.tenant.otp.otp_code_resend_successfully'), 201);
        } catch (Exception $e) {
            return $e->getCode() === 400
                ? $this->errorResponse([], __('auth::app.tenant.otp.cant_resend_otp_code'), 400)
                : $this->errorResponse([], __('basemodule::app.something-went-wrong'), 500);
        }
    }
}
