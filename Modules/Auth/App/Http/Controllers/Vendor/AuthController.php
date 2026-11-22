<?php

declare(strict_types=1);

namespace Modules\Auth\App\Http\Controllers\Vendor;

use App\Http\Controllers\Controller;
use App\Traits\ApiResponseTrait;
use Exception;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Auth;
use Modules\Auth\App\Contracts\Vendor\AuthServiceInterface;
use Modules\Auth\App\Http\Requests\Vendor\UpdateVendorAdminFcmTokenRequest;
use Modules\Auth\App\Http\Requests\Vendor\UpdateVendorAdminRequest;
use Modules\Auth\App\Http\Requests\Vendor\VendorAdminLoginRequest;
use Modules\Auth\App\Http\Requests\Vendor\VendorChangePasswordRequest;
use Modules\VendorAdmin\App\Exceptions\VendorAdminPrivilegeDeniedException;
use Modules\VendorAdmin\App\resources\Vendor\VendorAdmin\VendorAdminResource;

class AuthController extends Controller
{
    use ApiResponseTrait;

    protected string $guard = 'vendor-api';

    public function __construct(
        protected AuthServiceInterface $authService
    ) {
        Auth::setDefaultDriver($this->guard);
        // SEC-011 — `refresh` is deliberately outside the auth middleware:
        // the access token is short lived, so renewal must accept a token
        // that is past `exp` but still inside the refresh window, which
        // `auth:<guard>` rejects. The revocation (`tkv`) check that
        // middleware performs is re-applied in AuthService::refreshToken().
        $this->middleware('auth:'.$this->guard)->except(['login', 'refresh']);
    }

    public function login(VendorAdminLoginRequest $request): JsonResponse
    {
        try {
            $loginData = $this->authService->login($request->only(['identity', 'password']));

            return $this->successResponse([
                'vendor_admin' => new VendorAdminResource($loginData['vendor_admin'], includeRolePermissions: true),
                'token' => $loginData['token'],
                'expires_in_minutes' => $loginData['expires_in_minutes'],
                // SEC-011 — clients need the refresh window to tell an
                // expired access token (renew it) apart from a dead
                // session (sign in again).
                'refresh_expires_in_minutes' => $loginData['refresh_expires_in_minutes'],
            ], __('auth::app.vendor.login.success'), 200);
        } catch (Exception $e) {
            return match ($e->getCode()) {
                400 => $this->errorResponse([], __('auth::app.vendor.login.account-blocked'), 400),
                401 => $this->errorResponse([], __('auth::app.vendor.login.invalid-credentials'), 401),
                403 => $this->errorResponse([], __('auth::app.vendor.login.account-inactive'), 403),
                429 => $this->errorResponse([], __('auth::app.vendor.login.account-temporarily-blocked'), 429),
                default => $this->errorResponse([], __('basemodule::app.something-went-wrong'), 500),
            };
        }
    }

    public function get(): JsonResponse
    {
        try {
            $vendorAdmin = $this->authService->getAuthenticatedVendorAdmin()->load(['role', 'vendor']);

            return $this->successResponse(new VendorAdminResource($vendorAdmin, includeRolePermissions: true));
        } catch (Exception $e) {
            return $this->errorResponse([], __('basemodule::app.something-went-wrong'), 500);
        }
    }

    public function update(UpdateVendorAdminRequest $request): JsonResponse
    {
        try {
            $vendorAdmin = $this->authService->updateProfile($request->validated());

            return $this->successResponse(
                new VendorAdminResource($vendorAdmin->load(['role', 'vendor']), includeRolePermissions: true),
                __('auth::app.vendor.profile.updated')
            );
        } catch (Exception $e) {
            return $this->errorResponse([], __('basemodule::app.something-went-wrong'), 500);
        }
    }

    public function updatePassword(VendorChangePasswordRequest $request): JsonResponse
    {
        try {
            $this->authService->updatePassword(
                $this->authService->getAuthenticatedVendorAdmin(),
                $request->validated()
            );

            return $this->successResponse([], __('auth::app.vendor.password.updated'));
        } catch (Exception $e) {
            return $e->getCode() === 401
                ? $this->errorResponse([], __('auth::app.vendor.password.old-password-incorrect'), 401)
                : $this->errorResponse([], __('basemodule::app.something-went-wrong'), 500);
        }
    }

    public function destroy(): JsonResponse
    {
        try {
            $this->authService->logout();

            return $this->messageResponse(__('auth::app.vendor.logout.success'), true);
        } catch (Exception $e) {
            return $this->errorResponse([], __('basemodule::app.something-went-wrong'), 500);
        }
    }

    public function refresh(): JsonResponse
    {
        try {
            return $this->successResponse(
                $this->authService->refreshToken(),
                __('auth::app.vendor.token.refreshed'),
                200
            );
        } catch (Exception $e) {
            // SEC-011 — an unusable or revoked token is a 401, not a server
            // fault: the client distinguishes "renew failed, sign in again"
            // from "the backend is broken, retry" purely by status.
            if ($e->getCode() === 401) {
                return $this->errorResponse([], __('auth::app.vendor.token.refresh_failed'), 401);
            }

            return $this->errorResponse([], __('basemodule::app.something-went-wrong'), 500);
        }
    }

    public function setFcmToken(UpdateVendorAdminFcmTokenRequest $request): JsonResponse
    {
        try {
            $updated = $this->authService->setFcmToken($request->validated());

            return $updated
                ? $this->messageResponse(__('auth::app.vendor.fcm-token.updated-successfully'), true, 201)
                : $this->messageResponse(__('auth::app.vendor.fcm-token.updated-failed'), false, 400);
        } catch (Exception $e) {
            return $this->errorResponse([], __('basemodule::app.something-went-wrong'), 500);
        }
    }

    public function deleteAccount(): JsonResponse
    {
        try {
            $id = auth()->guard($this->guard)->id();
            $deleted = $this->authService->deleteAccount($id);

            return $deleted
                ? $this->messageResponse(__('auth::app.vendor.account.delete-successfully'), true)
                : $this->messageResponse(__('auth::app.vendor.account.delete-failed'), false, 400);
        } catch (VendorAdminPrivilegeDeniedException $e) {
            return $this->errorResponse([], $e->getMessage(), 403);
        } catch (Exception $e) {
            return $this->errorResponse([], __('basemodule::app.something-went-wrong'), 500);
        }
    }
}
