<?php

declare(strict_types=1);

namespace Modules\Auth\App\Http\Controllers\Tenant;

use App\Http\Controllers\Controller;
use App\Traits\ApiResponseTrait;
use Exception;
use Illuminate\Http\JsonResponse;
use Modules\Auth\App\Contracts\Tenant\PasswordResetServiceInterface;
use Modules\Tenant\App\Http\Requests\Tenant\Auth\ForgotPasswordRequest;
use Modules\Tenant\App\Http\Requests\Tenant\Auth\ForgotPasswordResentCodeRequest;

class ForgotPasswordController extends Controller
{
    use ApiResponseTrait;

    public function __construct(
        protected PasswordResetServiceInterface $passwordResetService
    ) {}

    public function forgot(ForgotPasswordRequest $request): JsonResponse
    {
        try {
            $this->passwordResetService->sendForgotPasswordOtp($request->validated()['email']);

            return $this->successResponse([], __('auth::app.tenant.forgotPassword.otp_code_email_sent_successfully'));
        } catch (Exception $e) {
            return $e->getCode() === 404
                ? $this->errorResponse([], __('auth::app.tenant.forgotPassword.not_found'), 404)
                : $this->errorResponse([], __('basemodule::app.something-went-wrong'), 500);
        }
    }

    public function resendCode(ForgotPasswordResentCodeRequest $request): JsonResponse
    {
        try {
            $this->passwordResetService->resendOtpCode($request->validated()['email']);

            return $this->successResponse([], __('auth::app.tenant.otp.otp_code_resend_successfully'), 201);
        } catch (Exception $e) {
            return match ($e->getCode()) {
                404     => $this->errorResponse([], __('auth::app.tenant.forgotPassword.not_found'), 404),
                400     => $this->errorResponse([], __('auth::app.tenant.otp.cant_resend_otp_code'), 400),
                default => $this->errorResponse([], __('basemodule::app.something-went-wrong'), 500),
            };
        }
    }
}
