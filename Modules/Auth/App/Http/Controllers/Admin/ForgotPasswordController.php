<?php

declare(strict_types=1);

namespace Modules\Auth\App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Traits\ApiResponseTrait;
use Exception;
use Illuminate\Http\JsonResponse;
use Modules\Auth\App\Http\Requests\Admin\ForgotPasswordRequest;
use Modules\Auth\App\Http\Requests\Admin\ForgotPasswordResentCodeRequest;
use Modules\Auth\App\Contracts\Admin\PasswordResetServiceInterface;

class ForgotPasswordController extends Controller
{
    use ApiResponseTrait;

    public function __construct(
        protected PasswordResetServiceInterface $passwordResetService
    ) {}

    public function forgot(ForgotPasswordRequest $request): JsonResponse
    {
        try {
            $email     = $request->validated()['email'];
            $activeOtp = $this->passwordResetService->checkOtpCodeExpirationByAdminId(
                $this->resolveAdminIdByEmail($email)
            );

            if ($activeOtp) {
                return $this->errorResponse([], __('auth::app.admin.otp.already_sent_otp_code'), 400);
            }

            $this->passwordResetService->sendForgotPasswordOtp($email);

            return $this->successResponse([], __('auth::app.admin.forgotPassword.otp_code_email_sent_successfully'));
        } catch (Exception $e) {
            return $this->handleException($e, [
                404 => __('auth::app.admin.forgotPassword.not_found'),
            ]);
        }
    }

    public function resendCode(ForgotPasswordResentCodeRequest $request): JsonResponse
    {
        try {
            $email     = $request->validated()['email'];
            $activeOtp = $this->passwordResetService->checkOtpCodeExpirationByAdminId(
                $this->resolveAdminIdByEmail($email)
            );

            if ($activeOtp) {
                return $this->errorResponse([], __('auth::app.admin.otp.already_sent_otp_code'), 400);
            }

            $this->passwordResetService->resendOtpCode($email);

            return $this->successResponse([], __('auth::app.admin.otp.otp_code_resend_successfully'), 201);
        } catch (Exception $e) {
            return $this->handleException($e, [
                404 => __('auth::app.admin.forgotPassword.not_found'),
                400 => __('auth::app.admin.otp.cant_resend_otp_code'),
            ]);
        }
    }

    private function resolveAdminIdByEmail(string $email): int
    {
        $admin = \Illuminate\Support\Facades\DB::table('admins')->where('email', $email)->first();

        return $admin ? (int) $admin->id : 0;
    }

    private function handleException(Exception $e, array $codeMessages): JsonResponse
    {
        $code    = $e->getCode();
        $message = $codeMessages[$code] ?? __('basemodule::app.something-went-wrong');
        $status  = in_array($code, [400, 404]) ? $code : 500;

        return $this->errorResponse([], $message, $status);
    }
}
