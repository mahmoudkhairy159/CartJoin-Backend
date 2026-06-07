<?php

declare(strict_types=1);

namespace Modules\Admin\App\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Traits\ApiResponseTrait;
use Exception;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Auth;
use Modules\Admin\App\Contracts\PasswordResetServiceInterface;
use Modules\Admin\App\Http\Requests\Auth\ForgotPasswordRequest;
use Modules\Admin\App\Http\Requests\Auth\ForgotPasswordResentCodeRequest;
use Modules\Admin\App\Repositories\AdminRepository;

class ForgotPasswordController extends Controller
{
    use ApiResponseTrait;

    protected string $guard;
    protected array $_config;

    public function __construct(
        protected PasswordResetServiceInterface $passwordResetService,
        protected AdminRepository $adminRepository
    ) {
        $this->guard = 'admin-api';
        Auth::setDefaultDriver($this->guard);
        $this->_config = request('_config') ?? [];
    }

    /**
     * Send forgot password OTP
     *
     * @param ForgotPasswordRequest $request
     * @return JsonResponse
     */
    public function forgot(ForgotPasswordRequest $request): JsonResponse
    {
        try {
            $credentials = $request->validated();
            $admin = $this->adminRepository->where(['email' => $credentials['email']])->first();

            if (!$admin) {
                return $this->errorResponse(
                    [],
                    __('admin::app.auth.forgotPassword.admin_not_found'),
                    404
                );
            }

            $activeOtp = $this->passwordResetService->checkOtpCodeExpirationByAdminId($admin->id);

            if ($activeOtp) {
                return $this->errorResponse(
                    [],
                    __('admin::app.auth.otp.already_sent_otp_code'),
                    400
                );
            }
            $this->passwordResetService->sendForgotPasswordOtp($credentials['email']);

            return $this->successResponse(
                [],
                __('admin::app.auth.forgotPassword.otp_code_email_sent_successfully'),
                200
            );
        } catch (Exception $e) {
            $statusCode = 500;
            $message = $e->getMessage();

            // Handle specific exception types and codes
            if ($e->getCode() === 404) {
                $statusCode = 404;
                $message = __('admin::app.auth.forgotPassword.admin_not_found');
            } elseif ($e instanceof \Illuminate\Database\QueryException) {
                // Handle database exceptions (like constraint violations)
                $statusCode = 400;
                $message = __('admin::app.auth.forgotPassword.admin_not_found');
            }

            return $this->errorResponse(
                [$e->getMessage()],
                $message,
                $statusCode
            );
        }
    }

    /**
     * Resend OTP code
     *
     * @param ForgotPasswordResentCodeRequest $request
     * @return JsonResponse
     */
    public function resendCode(ForgotPasswordResentCodeRequest $request): JsonResponse
    {
        try {
            $credentials = $request->validated();
            $admin = $this->adminRepository->where(['email' => $credentials['email']])->first();

            if (!$admin) {
                return $this->errorResponse(
                    [],
                    __('admin::app.auth.forgotPassword.admin_not_found'),
                    404
                );
            }

            $activeOtp = $this->passwordResetService->checkOtpCodeExpirationByAdminId($admin->id);

            if ($activeOtp) {
                return $this->errorResponse(
                    [],
                    __('admin::app.auth.otp.already_sent_otp_code'),
                    400
                );
            }
            $this->passwordResetService->resendOtpCode($credentials['email']);

            return $this->successResponse(
                [],
                __('admin::app.auth.otp.otp_code_resend_successfully'),
                201
            );
        } catch (Exception $e) {
            $statusCode = 500;
            $message = $e->getMessage();

            // Handle specific exception types and codes
            if ($e->getCode() === 404) {
                $statusCode = 404;
                $message = __('admin::app.auth.forgotPassword.admin_not_found');
            } elseif ($e->getCode() === 400) {
                $statusCode = 400;
                $message = __('admin::app.auth.otp.cant_resend_otp_code');
            } elseif ($e instanceof \Illuminate\Database\QueryException) {
                // Handle database exceptions (like constraint violations)
                $statusCode = 400;
                $message = __('admin::app.auth.otp.cant_resend_otp_code');
            }

            return $this->errorResponse(
                [$e->getMessage()],
                $message,
                $statusCode
            );
        }
    }
}
