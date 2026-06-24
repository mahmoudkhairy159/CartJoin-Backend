<?php

declare(strict_types=1);

namespace Modules\Auth\App\Http\Controllers\Vendor;

use App\Http\Controllers\Controller;
use App\Traits\ApiResponseTrait;
use Illuminate\Http\JsonResponse;
use Modules\Auth\App\Contracts\Vendor\PasswordResetServiceInterface;

/**
 * Vendor-admin reset-password controller (stub).
 * Implement once the Vendor module is available.
 */
class ResetPasswordController extends Controller
{
    use ApiResponseTrait;

    public function __construct(
        protected PasswordResetServiceInterface $passwordResetService
    ) {}

    public function reset(): JsonResponse
    {
        return $this->errorResponse([], __('auth::app.vendor.not-implemented'), 501);
    }

    public function verify(): JsonResponse
    {
        return $this->errorResponse([], __('auth::app.vendor.not-implemented'), 501);
    }
}
