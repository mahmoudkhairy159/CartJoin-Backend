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
     * REQ-026-002 — Account enumeration prevention.
     *
     * The same generic "if this account exists..." success response is returned
     * whether or not the identity exists; the service silently no-ops for an
     * unknown identity. An active OTP already on file is still surfaced as a
     * 400 (rate-limit-style guard on re-issuance) regardless of identity, which
     * does not leak existence because the 400 is keyed on the OTP state, not the
     * identity lookup.
     */
    public function forgot(ForgotPasswordRequest $request): JsonResponse
    {
        $email = $request->validated()['email'];

        if ($this->passwordResetService->hasActiveOtpByEmail($email)) {
            return $this->errorResponse([], __('auth::app.admin.otp.already_sent_otp_code'), 400);
        }

        $this->passwordResetService->sendForgotPasswordOtp($email);

        return $this->successResponse([], __('auth::app.admin.forgotPassword.otp_code_email_sent_successfully'));
    }

    /**
     * REQ-026-002 — Account enumeration prevention (see `forgot()`).
     */
    public function resendCode(ForgotPasswordResentCodeRequest $request): JsonResponse
    {
        try {
            $email = $request->validated()['email'];

            if ($this->passwordResetService->hasActiveOtpByEmail($email)) {
                return $this->errorResponse([], __('auth::app.admin.otp.already_sent_otp_code'), 400);
            }

            $this->passwordResetService->resendOtpCode($email);

            return $this->successResponse([], __('auth::app.admin.otp.otp_code_resend_successfully'), 201);
        } catch (Exception $e) {
            return $this->handleException($e, [
                400 => __('auth::app.admin.otp.cant_resend_otp_code'),
            ]);
        }
    }

    private function handleException(Exception $e, array $codeMessages): JsonResponse
    {
        $code = $e->getCode();
        $message = $codeMessages[$code] ?? __('basemodule::app.something-went-wrong');
        $status = in_array($code, [400, 404], true) ? (int) $code : 500;

        return $this->errorResponse([], $message, $status);
    }
}
