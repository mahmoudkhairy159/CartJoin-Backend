<?php

declare(strict_types=1);

namespace Modules\Auth\App\Http\Controllers\User;

use App\Http\Controllers\Controller;
use App\Traits\ApiResponseTrait;
use Exception;
use Illuminate\Http\JsonResponse;
use Modules\Auth\App\Contracts\User\PasswordResetServiceInterface;
use Modules\User\App\Http\Requests\User\Auth\ForgotPasswordRequest;

class ForgotPasswordController extends Controller
{
    use ApiResponseTrait;

    public function __construct(
        protected PasswordResetServiceInterface $passwordResetService
    ) {}

    public function forgot(ForgotPasswordRequest $request): JsonResponse
    {
        try {
            $this->passwordResetService->sendForgotPasswordOtp((string) $request->identity);

            return $this->successResponse([], __('auth::app.user.otp.sent_successfully'), 201);
        } catch (Exception $e) {
            return $e->getCode() === 404
                ? $this->errorResponse([], __('auth::app.user.resetPassword.not_found'), 404)
                : $this->errorResponse([], __('basemodule::app.something-went-wrong'), 500);
        }
    }

    public function resend(ForgotPasswordRequest $request): JsonResponse
    {
        try {
            $this->passwordResetService->resendOtp((string) $request->identity);

            return $this->successResponse([], __('auth::app.user.otp.sent_successfully'), 201);
        } catch (Exception $e) {
            return match ($e->getCode()) {
                404     => $this->errorResponse([], __('auth::app.user.resetPassword.not_found'), 404),
                400     => $this->errorResponse([], __('auth::app.user.otp.cant_send'), 400),
                default => $this->errorResponse([], __('basemodule::app.something-went-wrong'), 500),
            };
        }
    }
}
