<?php

declare(strict_types=1);

namespace Modules\Auth\App\Http\Controllers\Vendor;

use App\Http\Controllers\Controller;
use App\Traits\ApiResponseTrait;
use Exception;
use Illuminate\Http\JsonResponse;
use Modules\Auth\App\Contracts\Vendor\PasswordResetServiceInterface;
use Modules\Auth\App\Http\Requests\Vendor\VendorResetPasswordRequest;
use Modules\Auth\App\Http\Requests\Vendor\VendorVerifyResetPasswordRequest;

class ResetPasswordController extends Controller
{
    use ApiResponseTrait;

    public function __construct(
        protected PasswordResetServiceInterface $passwordResetService
    ) {}

    public function reset(VendorResetPasswordRequest $request): JsonResponse
    {
        try {
            $credentials = $request->only('email', 'password', 'code');

            $this->passwordResetService->resetPassword(
                $credentials['email'],
                $credentials['password'],
                $credentials['code']
            );

            return $this->successResponse([], __('auth::app.vendor.resetPassword.reset-successfully'));
        } catch (Exception $e) {
            // REQ-026-002: unknown identity now fails through the same "invalid
            // OTP" branch as a wrong code (service returns 400 either way), so
            // the 404 mapping is intentionally dropped.
            return $e->getCode() === 400
                ? $this->errorResponse([], __('auth::app.vendor.otp.invalid_otp'), 400)
                : $this->errorResponse([], __('basemodule::app.something-went-wrong'), 500);
        }
    }

    public function verify(VendorVerifyResetPasswordRequest $request): JsonResponse
    {
        try {
            $data = $request->validated();

            $this->passwordResetService->verifyOtpCode($data['email'], $data['code']);

            return $this->successResponse([], __('auth::app.vendor.otp.valid_otp'), 200);
        } catch (Exception $e) {
            // REQ-026-002: see reset() — unknown identity is indistinguishable
            // from a wrong code.
            return $e->getCode() === 400
                ? $this->errorResponse([], __('auth::app.vendor.otp.invalid_otp'), 400)
                : $this->errorResponse([], __('basemodule::app.something-went-wrong'), 500);
        }
    }
}
