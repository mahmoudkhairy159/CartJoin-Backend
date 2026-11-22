<?php

declare(strict_types=1);

namespace Modules\Auth\App\Http\Controllers\User;

use App\Http\Controllers\Controller;
use App\Traits\ApiResponseTrait;
use Exception;
use Illuminate\Http\JsonResponse;
use Modules\Auth\App\Contracts\User\PasswordResetServiceInterface;
use Modules\Auth\App\Http\Requests\User\ForgotPasswordRequest;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

class ForgotPasswordController extends Controller
{
    use ApiResponseTrait;

    public function __construct(
        protected PasswordResetServiceInterface $passwordResetService
    ) {}

    /**
     * REQ-026-002 — Account enumeration prevention.
     *
     * The same generic "OTP sent" success response is returned whether or not
     * the identity exists; the service silently no-ops for an unknown identity.
     */
    public function forgot(ForgotPasswordRequest $request): JsonResponse
    {
        try {
            $this->passwordResetService->sendForgotPasswordOtp((string) $request->identity);

            return $this->successResponse([], __('auth::customer.recovery_requested'), 201)->header('Cache-Control', 'no-store');
        } catch (HttpExceptionInterface $e) {
            throw $e;
        } catch (Exception $e) {
            return $e->getCode() === 400
                ? $this->errorResponse([], __('auth::app.user.otp.cant_send'), 400)
                : $this->errorResponse([], __('basemodule::app.something-went-wrong'), 500);
        }
    }

    /**
     * REQ-026-002 — see forgot().
     */
    public function resend(ForgotPasswordRequest $request): JsonResponse
    {
        try {
            $this->passwordResetService->resendOtp((string) $request->identity);

            return $this->successResponse([], __('auth::customer.recovery_requested'), 201)->header('Cache-Control', 'no-store');
        } catch (HttpExceptionInterface $e) {
            throw $e;
        } catch (Exception $e) {
            return $e->getCode() === 400
                ? $this->errorResponse([], __('auth::app.user.otp.cant_send'), 400)
                : $this->errorResponse([], __('basemodule::app.something-went-wrong'), 500);
        }
    }
}
