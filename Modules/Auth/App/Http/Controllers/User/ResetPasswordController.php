<?php

declare(strict_types=1);

namespace Modules\Auth\App\Http\Controllers\User;

use App\Http\Controllers\Controller;
use App\Traits\ApiResponseTrait;
use Exception;
use Illuminate\Http\JsonResponse;
use Modules\Auth\App\Contracts\User\PasswordResetServiceInterface;
use Modules\Auth\App\Http\Requests\User\ResetPasswordRequest;
use Modules\Auth\App\Http\Requests\User\VerifyPasswordResetOtpRequest;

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

            return $this->successResponse([], __('auth::app.user.resetPassword.reset-successfully'))->header('Cache-Control', 'no-store');
        } catch (Exception $e) {
            // REQ-026-002: unknown identity now fails through the same "invalid
            // OTP" branch as a wrong code (service returns 400 either way), so
            // the 404 mapping is intentionally dropped.
            return $e->getCode() === 400
                ? $this->errorResponse([], __('auth::app.user.verification.invalid_otp'), 400)
                : $this->errorResponse([], __('basemodule::app.something-went-wrong'), 500);
        }
    }

    public function verify(VerifyPasswordResetOtpRequest $request): JsonResponse
    {
        try {
            $this->passwordResetService->verifyOtp($request->validated());

            return $this->successResponse([], __('auth::app.user.otp.valid_otp'), 200)->header('Cache-Control', 'no-store');
        } catch (Exception $e) {
            // REQ-026-002: see reset() — unknown identity is indistinguishable
            // from a wrong code.
            return $e->getCode() === 400
                ? $this->errorResponse([], __('auth::app.user.otp.invalid_otp'), 400)
                : $this->errorResponse([], __('basemodule::app.something-went-wrong'), 500);
        }
    }
}
