<?php

declare(strict_types=1);

namespace Modules\Auth\App\Http\Controllers\Vendor;

use App\Http\Controllers\Controller;
use App\Traits\ApiResponseTrait;
use Illuminate\Http\JsonResponse;
use Modules\Auth\App\Contracts\Vendor\AuthServiceInterface;

/**
 * Vendor-admin authentication controller.
 * Implement once the Vendor module (VendorAdmin model, guard, requests) is ready.
 */
class AuthController extends Controller
{
    use ApiResponseTrait;

    protected string $guard = 'vendor-api';

    public function __construct(
        protected AuthServiceInterface $authService
    ) {}

    public function create(): JsonResponse
    {
        return $this->errorResponse([], __('auth::app.vendor.not-implemented'), 501);
    }

    public function get(): JsonResponse
    {
        return $this->errorResponse([], __('auth::app.vendor.not-implemented'), 501);
    }

    public function update(): JsonResponse
    {
        return $this->errorResponse([], __('auth::app.vendor.not-implemented'), 501);
    }

    public function destroy(): JsonResponse
    {
        try {
            $this->authService->logout();

            return $this->messageResponse(__('auth::app.vendor.auth.logout-success'), true);
        } catch (\Exception $e) {
            return $this->errorResponse([], __('basemodule::app.something-went-wrong'), 500);
        }
    }

    public function refresh(): JsonResponse
    {
        try {
            return $this->successResponse(
                $this->authService->refreshToken(),
                __('auth::app.vendor.auth.token-refreshed'),
                201
            );
        } catch (\Exception $e) {
            return $this->errorResponse([], __('basemodule::app.something-went-wrong'), 500);
        }
    }
}
