<?php

declare(strict_types=1);

namespace Modules\Auth\App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Traits\ApiResponseTrait;
use Exception;
use Illuminate\Http\JsonResponse;
use Modules\Auth\App\Http\Requests\Admin\AdminResetPasswordRequest;
use Modules\Auth\App\Http\Requests\Admin\AdminVerifyResetPasswordRequest;
use Modules\Auth\App\Contracts\Admin\PasswordResetServiceInterface;

class ResetPasswordController extends Controller
{
    use ApiResponseTrait;

    public function __construct(
        protected PasswordResetServiceInterface $passwordResetService
    ) {}

    public function reset(AdminResetPasswordRequest $request): JsonResponse
    {
        try {
            $credentials = $request->only('email', 'password', 'code');

            $this->passwordResetService->resetPassword(
                $credentials['email'],
                $credentials['password'],
                $credentials['code']
            );

            return $this->successResponse([], __('auth::app.admin.resetPassword.reset-successfully'));
        } catch (Exception $e) {
            return match ($e->getCode()) {
                404     => $this->errorResponse([], __('auth::app.admin.forgotPassword.not_found'), 404),
                400     => $this->errorResponse([], __('auth::app.admin.otp.invalid_otp'), 400),
                default => $this->errorResponse([], __('basemodule::app.something-went-wrong'), 500),
            };
        }
    }

    public function verify(AdminVerifyResetPasswordRequest $request): JsonResponse
    {
        try {
            $data = $request->validated();

            $this->passwordResetService->verifyOtpCode($data['email'], $data['code']);

            return $this->successResponse([], __('auth::app.admin.otp.valid_otp'), 201);
        } catch (Exception $e) {
            return match ($e->getCode()) {
                404     => $this->errorResponse([], __('auth::app.admin.forgotPassword.not_found'), 404),
                400     => $this->errorResponse([], __('auth::app.admin.otp.invalid_otp'), 400),
                default => $this->errorResponse([], __('basemodule::app.something-went-wrong'), 500),
            };
        }
    }
}
