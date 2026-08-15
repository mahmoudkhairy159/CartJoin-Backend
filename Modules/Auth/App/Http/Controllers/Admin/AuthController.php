<?php

declare(strict_types=1);

namespace Modules\Auth\App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Traits\ApiResponseTrait;
use Exception;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Auth;
use Modules\Admin\App\Http\Requests\Admin\UpdateFcmTokenRequest;
use Modules\Admin\App\resources\Admin\AdminResource;
use Modules\Auth\App\Contracts\Admin\AuthServiceInterface;
use Modules\Auth\App\Http\Requests\Admin\AdminChangePasswordRequest;
use Modules\Auth\App\Http\Requests\Admin\AdminLoginRequest;
use Modules\Auth\App\Http\Requests\Admin\AuthUpdateAdminRequest;

class AuthController extends Controller
{
    use ApiResponseTrait;

    protected string $guard = 'admin-api';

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

    public function login(AdminLoginRequest $request): JsonResponse
    {
        try {
            $loginData = $this->authService->login($request->only(['identity', 'password']));

            return $this->successResponse([
                'admin' => new AdminResource($loginData['admin']),
                'token' => $loginData['token'],
                'expires_in_minutes' => $loginData['expires_in_minutes'],
                // SEC-011 — clients need the refresh window to tell an
                // expired access token (renew it) apart from a dead
                // session (sign in again).
                'refresh_expires_in_minutes' => $loginData['refresh_expires_in_minutes'],
            ], __('auth::app.admin.login.success'), 200);
        } catch (Exception $e) {
            return match ($e->getCode()) {
                // API-001 — normalized to 401 across all four guards; Tenant
                // and Vendor already returned 401 for the same failure code.
                401 => $this->errorResponse([], __('auth::app.admin.login.failed'), 401),
                400 => $this->errorResponse([], __('auth::app.admin.login.account_blocked'), 400),
                403 => $this->errorResponse([], __('auth::app.admin.login.account_inactive'), 403),
                429 => $this->errorResponse([], __('auth::app.admin.login.temporarily_blocked'), 429),
                default => $this->errorResponse([], __('basemodule::app.something-went-wrong'), 500),
            };
        }
    }

    public function get(): JsonResponse
    {
        try {
            return $this->successResponse(
                new AdminResource($this->authService->getAuthenticatedAdmin()),
                __('auth::app.admin.profile.retrieved_successfully')
            );
        } catch (Exception $e) {
            return $this->errorResponse([], __('basemodule::app.something-went-wrong'), 500);
        }
    }

    public function update(AuthUpdateAdminRequest $request): JsonResponse
    {
        try {
            // SEC-007 — password intentionally excluded; AuthUpdateAdminRequest
            // no longer validates it, so it can never reach the service.
            $admin = $this->authService->updateProfile(
                $request->only('name', 'username', 'phone', 'email', 'birth_date', 'image')
            );

            return $this->successResponse(
                new AdminResource($admin),
                __('auth::app.admin.profile.updated_successfully')
            );
        } catch (Exception $e) {
            return $this->errorResponse([], __('basemodule::app.something-went-wrong'), 500);
        }
    }

    public function updatePassword(AdminChangePasswordRequest $request): JsonResponse
    {
        try {
            $this->authService->updatePassword(
                $this->authService->getAuthenticatedAdmin(),
                $request->validated()
            );

            return $this->successResponse([], __('auth::app.admin.password.updated'));
        } catch (Exception $e) {
            return $e->getCode() === 401
                ? $this->errorResponse([], __('auth::app.admin.password.old-password-incorrect'), 401)
                : $this->errorResponse([], __('basemodule::app.something-went-wrong'), 500);
        }
    }

    public function destroy(): JsonResponse
    {
        try {
            $this->authService->logout();

            return $this->messageResponse(__('auth::app.admin.logout.success'), true);
        } catch (Exception $e) {
            return $this->errorResponse([], __('basemodule::app.something-went-wrong'), 500);
        }
    }

    public function refresh(): JsonResponse
    {
        try {
            return $this->successResponse(
                $this->authService->refreshToken(),
                __('auth::app.admin.token.refresh_success'),
                200
            );
        } catch (Exception $e) {
            // SEC-011 — an unusable or revoked token is a 401, not a server
            // fault: the client distinguishes "renew failed, sign in again"
            // from "the backend is broken, retry" purely by status.
            if ($e->getCode() === 401) {
                return $this->errorResponse([], __('auth::app.admin.token.refresh_failed'), 401);
            }

            return $this->errorResponse([], __('basemodule::app.something-went-wrong'), 500);
        }
    }

    public function setFcmToken(UpdateFcmTokenRequest $request): JsonResponse
    {
        try {
            $updated = $this->authService->setFcmToken($request->validated());

            return $updated
                ? $this->messageResponse(__('auth::app.admin.fcm-token.updated-successfully'), true, 201)
                : $this->messageResponse(__('auth::app.admin.fcm-token.updated-failed'), false, 400);
        } catch (Exception $e) {
            return $this->errorResponse([], __('basemodule::app.something-went-wrong'), 500);
        }
    }

    public function getFcmToken(): JsonResponse
    {
        try {
            return $this->successResponse(
                $this->authService->getFcmToken(),
                __('auth::app.admin.fcm-token.retrieved-successfully')
            );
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
                ? $this->messageResponse(__('auth::app.admin.account.delete-successfully'), true)
                : $this->messageResponse(__('auth::app.admin.account.delete-failed'), false, 400);
        } catch (Exception $e) {
            return $this->errorResponse([], __('basemodule::app.something-went-wrong'), 500);
        }
    }
}
