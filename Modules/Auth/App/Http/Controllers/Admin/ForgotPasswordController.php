<?php

declare(strict_types=1);

namespace Modules\Auth\App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Traits\ApiResponseTrait;
use Exception;
use Illuminate\Http\JsonResponse;
use Modules\Auth\App\Contracts\Admin\PasswordResetServiceInterface;
use Modules\Auth\App\Http\Requests\Admin\ForgotPasswordRequest;
use Modules\Auth\App\Http\Requests\Admin\ForgotPasswordResentCodeRequest;

class ForgotPasswordController extends Controller
{
    use ApiResponseTrait;

    public function __construct(
        protected PasswordResetServiceInterface $passwordResetService
    ) {}

    /**
     * SEC-005 / REQ-026-002 — Account enumeration prevention.
     *
     * The same generic "OTP sent" success response is returned whether or not
     * the identity exists, and regardless of whether an OTP was already
     * active for it: the service silently no-ops in both cases instead of
     * surfacing a distinguishable "already sent" failure.
     */
    public function forgot(ForgotPasswordRequest $request): JsonResponse
    {
        $this->passwordResetService->sendForgotPasswordOtp($request->validated()['email']);

        return $this->successResponse([], __('auth::app.admin.forgotPassword.otp_code_email_sent_successfully'));
    }

    /**
     * SEC-005 / REQ-026-002 — Account enumeration prevention (see `forgot()`).
     */
    public function resendCode(ForgotPasswordResentCodeRequest $request): JsonResponse
    {
        try {
            $this->passwordResetService->resendOtpCode($request->validated()['email']);

            return $this->successResponse([], __('auth::app.admin.otp.otp_code_resend_successfully'), 201);
        } catch (Exception $e) {
            return $this->errorResponse([], __('basemodule::app.something-went-wrong'), 500);
        }
    }
}
