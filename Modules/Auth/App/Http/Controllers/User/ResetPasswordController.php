<?php

declare(strict_types=1);

namespace Modules\Auth\App\Http\Controllers\User;

use App\Http\Controllers\Controller;
use App\Traits\ApiResponseTrait;
use Exception;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\Auth\App\Contracts\User\PasswordResetServiceInterface;
use Modules\Auth\App\Http\Requests\User\ResetPasswordRequest;

class ResetPasswordController extends Controller
{
    use ApiResponseTrait;

    public function __construct(
        protected PasswordResetServiceInterface $passwordResetService
    ) {}

    public function reset(ResetPasswordRequest $request): JsonResponse
    {
        try {
            $this->passwordResetService->resetPassword($request);

            return $this->successResponse([], __('auth::app.user.resetPassword.reset-successfully'));
        } catch (Exception $e) {
            return match ($e->getCode()) {
                404 => $this->errorResponse([], __('auth::app.user.resetPassword.not_found'), 404),
                400 => $this->errorResponse([], __('auth::app.user.verification.invalid_otp'), 400),
                default => $this->errorResponse([], __('basemodule::app.something-went-wrong'), 500),
            };
        }
    }

    public function verify(Request $request): JsonResponse
    {
        try {
            $this->passwordResetService->verifyOtp($request->only(['identity', 'code', 'phone']));

            return $this->successResponse([], __('auth::app.user.otp.valid_otp'), 200);
        } catch (Exception $e) {
            return match ($e->getCode()) {
                404 => $this->errorResponse([], __('auth::app.user.resetPassword.not_found'), 404),
                400 => $this->errorResponse([], __('auth::app.user.otp.invalid_otp'), 400),
                default => $this->errorResponse([], __('basemodule::app.something-went-wrong'), 500),
            };
        }
    }
}
