<?php

declare(strict_types=1);

namespace Modules\Auth\App\Http\Controllers\Tenant;

use App\Exceptions\Tenancy\TenantNotResolvable;
use App\Http\Controllers\Controller;
use App\Traits\ApiResponseTrait;
use Exception;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Modules\Auth\App\Contracts\Tenant\AuthServiceInterface;
use Modules\Auth\App\Http\Requests\Tenant\AuthUpdateTenantAdminRequest;
use Modules\Auth\App\Http\Requests\Tenant\TenantAdminLoginRequest;
use Modules\Auth\App\Http\Requests\Tenant\UpdateTenantAdminPasswordRequest;
use Modules\TenantAdmin\App\Http\Requests\Tenant\TenantAdmin\UpdateTenantAdminFcmTokenRequest;
use Modules\TenantAdmin\App\resources\Tenant\TenantAdmin\TenantAdminResource;

class AuthController extends Controller
{
    use ApiResponseTrait;

    protected string $guard = 'tenant-api';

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

    public function login(TenantAdminLoginRequest $request): JsonResponse
    {
        try {
            $loginData = $this->authService->login($request->only(['identity', 'password']));

            return $this->successResponse([
                'tenant_admin' => new TenantAdminResource($loginData['tenant_admin']),
                'token' => $loginData['token'],
                'expires_in_minutes' => $loginData['expires_in_minutes'],
                // SEC-011 — clients need the refresh window to tell an
                // expired access token (renew it) apart from a dead
                // session (sign in again).
                'refresh_expires_in_minutes' => $loginData['refresh_expires_in_minutes'],
            ], __('auth::app.tenant.login.success'), 200);
        } catch (TenantNotResolvable $e) {
            throw $e;
        } catch (Exception $e) {
            return match ($e->getCode()) {
                400 => $this->errorResponse([], __('auth::app.tenant.login.account-blocked'), 400),
                401 => $this->errorResponse([], __('auth::app.tenant.login.invalid-credentials'), 401),
                403 => $this->errorResponse([], __('auth::app.tenant.login.account-inactive'), 403),
                429 => $this->errorResponse([], __('auth::app.tenant.login.account-temporarily-blocked'), 429),
                default => $this->errorResponse([], __('basemodule::app.something-went-wrong'), 500),
            };
        }
    }

    public function get(): JsonResponse
    {
        try {
            $tenantAdmin = $this->authService->getAuthenticatedTenantAdmin()->load(['role']);

            return $this->successResponse(new TenantAdminResource($tenantAdmin));
        } catch (Exception $e) {
            return $this->errorResponse([], __('basemodule::app.something-went-wrong'), 500);
        }
    }

    /**
     * SEC-003 — self-service profile update. Uses the dedicated Auth request
     * (non-privileged personal fields only — no role_id/is_active/blocked/
     * password) instead of TenantAdmin's management request.
     */
    public function update(AuthUpdateTenantAdminRequest $request): JsonResponse
    {
        try {
            $updated = $this->authService->updateProfile($request->validated());

            return $this->successResponse(
                new TenantAdminResource($updated->load(['role', 'tenant', 'workingDays', 'dayOff'])),
                __('auth::app.tenant.profile.updated')
            );
        } catch (ValidationException $e) {
            throw $e;
        } catch (Exception $e) {
            return $e->getCode() === 401
                ? $this->errorResponse([], __('auth::app.tenant.password.old-password-incorrect'), 401)
                : $this->errorResponse([], __('basemodule::app.something-went-wrong'), 500);
        }
    }

    public function updatePassword(UpdateTenantAdminPasswordRequest $request): JsonResponse
    {
        try {
            $this->authService->updatePassword(
                $this->authService->getAuthenticatedTenantAdmin(),
                $request->all()
            );

            return $this->successResponse([], __('auth::app.tenant.password.updated'));
        } catch (Exception $e) {
            return $e->getCode() === 401
                ? $this->errorResponse([], __('auth::app.tenant.password.old-password-incorrect'), 401)
                : $this->errorResponse([], __('basemodule::app.something-went-wrong'), 500);
        }
    }

    public function destroy(): JsonResponse
    {
        try {
            $this->authService->logout();

            return $this->messageResponse(__('auth::app.tenant.logout.success'), true);
        } catch (Exception $e) {
            return $this->errorResponse([], __('basemodule::app.something-went-wrong'), 500);
        }
    }

    public function refresh(): JsonResponse
    {
        try {
            return $this->successResponse(
                $this->authService->refreshToken(),
                __('auth::app.tenant.token.refreshed'),
                200
            );
        } catch (Exception $e) {
            // SEC-011 — an unusable or revoked token is a 401, not a server
            // fault: the client distinguishes "renew failed, sign in again"
            // from "the backend is broken, retry" purely by status.
            if ($e->getCode() === 401) {
                return $this->errorResponse([], __('auth::app.tenant.token.refresh_failed'), 401);
            }

            return $this->errorResponse([], __('basemodule::app.something-went-wrong'), 500);
        }
    }

    public function setFcmToken(UpdateTenantAdminFcmTokenRequest $request): JsonResponse
    {
        try {
            $updated = $this->authService->setFcmToken($request->validated());

            return $updated
                ? $this->messageResponse(__('auth::app.tenant.fcm-token.updated-successfully'), true, 201)
                : $this->messageResponse(__('auth::app.tenant.fcm-token.updated-failed'), false, 400);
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
                ? $this->messageResponse(__('auth::app.tenant.account.delete-successfully'), true)
                : $this->messageResponse(__('auth::app.tenant.account.delete-failed'), false, 400);
        } catch (HttpResponseException $e) {
            throw $e;
        } catch (Exception $e) {
            return $this->errorResponse([], __('basemodule::app.something-went-wrong'), 500);
        }
    }
}
