<?php

declare(strict_types=1);

namespace Modules\Admin\App\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Traits\ApiResponseTrait;
use Exception;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Auth;
use Modules\Admin\App\Contracts\PasswordResetServiceInterface;
use Modules\Admin\App\Http\Requests\Auth\AdminResetPasswordRequest;
use Modules\Admin\App\Http\Requests\Auth\AdminVerifyResetPasswordRequest;

class ResetPasswordController extends Controller
{
    use ApiResponseTrait;

    protected string $guard;
    protected array $_config;

    public function __construct(
        protected PasswordResetServiceInterface $passwordResetService
    ) {
        $this->guard = 'admin-api';
        Auth::setDefaultDriver($this->guard);
        $this->_config = request('_config') ?? [];
    }

    /**
     * Reset admin password
     *
     * @param AdminResetPasswordRequest $request
     * @return JsonResponse
     */
    public function reset(AdminResetPasswordRequest $request): JsonResponse
    {
        try {
            $credentials = $request->only('email', 'password', 'password_confirmation', 'code');

            $status = $this->passwordResetService->resetPassword(
                $credentials['email'],
                $credentials['password'],
                $credentials['code']
            );

            if ($status) {
                return $this->successResponse(
                    [],
                    __('admin::app.auth.resetPassword.reset-successfully'),
                    200
                );
            }

            return $this->errorResponse(
                [],
                __('admin::app.auth.resetPassword.reset-failed'),
                400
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
                $message = __('admin::app.auth.otp.invalid_otp');
            } elseif ($e instanceof \Illuminate\Database\QueryException) {
                // Handle database exceptions (like constraint violations)
                $statusCode = 400;
                $message = __('admin::app.auth.resetPassword.reset-failed');
            }

            return $this->errorResponse(
                [],
                $message,
                $statusCode
            );
        }
    }

    /**
     * Verify OTP code
     *
     * @param AdminVerifyResetPasswordRequest $request
     * @return JsonResponse
     */
    public function verify(AdminVerifyResetPasswordRequest $request): JsonResponse
    {
        try {
            $data = $request->validated();

            $this->passwordResetService->verifyOtpCode(
                $data['email'],
                $data['code']
            );

            return $this->successResponse(
                [],
                __('admin::app.auth.otp.valid_otp'),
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
                $message = __('admin::app.auth.otp.invalid_otp');
            } elseif ($e instanceof \Illuminate\Database\QueryException) {
                // Handle database exceptions (like constraint violations)
                $statusCode = 400;
                $message = __('admin::app.auth.otp.invalid_otp');
            }

            return $this->errorResponse(
                [$e->getMessage()],
                $message,
                $statusCode
            );
        }
    }
}
