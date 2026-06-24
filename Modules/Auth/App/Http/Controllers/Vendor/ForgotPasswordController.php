<?php

declare(strict_types=1);

namespace Modules\Auth\App\Http\Controllers\Vendor;

use App\Http\Controllers\Controller;
use App\Traits\ApiResponseTrait;
use Illuminate\Http\JsonResponse;
use Modules\Auth\App\Contracts\Vendor\PasswordResetServiceInterface;

/**
 * Vendor-admin password-reset controller (stub).
 * Implement once the Vendor module is available.
 */
class ForgotPasswordController extends Controller
{
    use ApiResponseTrait;

    public function __construct(
        protected PasswordResetServiceInterface $passwordResetService
    ) {}

    public function forgot(): JsonResponse
    {
        return $this->errorResponse([], __('auth::app.vendor.not-implemented'), 501);
    }

    public function resendCode(): JsonResponse
    {
        return $this->errorResponse([], __('auth::app.vendor.not-implemented'), 501);
    }
}
