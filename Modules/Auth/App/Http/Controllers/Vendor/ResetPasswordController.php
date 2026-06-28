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
            return match ($e->getCode()) {
                404 => $this->errorResponse([], __('auth::app.vendor.forgotPassword.admin_not_found'), 404),
                400 => $this->errorResponse([], __('auth::app.vendor.otp.invalid_otp'), 400),
                default => $this->errorResponse([], __('basemodule::app.something-went-wrong'), 500),
            };
        }
    }

    public function verify(VendorVerifyResetPasswordRequest $request): JsonResponse
    {
        try {
            $data = $request->validated();

            $this->passwordResetService->verifyOtpCode($data['email'], $data['code']);

            return $this->successResponse([], __('auth::app.vendor.otp.valid_otp'), 200);
        } catch (Exception $e) {
            return match ($e->getCode()) {
                404 => $this->errorResponse([], __('auth::app.vendor.forgotPassword.admin_not_found'), 404),
                400 => $this->errorResponse([], __('auth::app.vendor.otp.invalid_otp'), 400),
                default => $this->errorResponse([], __('basemodule::app.something-went-wrong'), 500),
            };
        }
    }
}
