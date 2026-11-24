<?php

declare(strict_types=1);

namespace Modules\Auth\App\Http\Controllers\User;

use App\Exceptions\Tenancy\TenantNotResolvable;
use App\Http\Controllers\Controller;
use App\Traits\ApiResponseTrait;
use Exception;
use Illuminate\Http\JsonResponse;
use Illuminate\Validation\ValidationException;
use Modules\Auth\App\Http\Requests\User\CloseAccountRequest;
use Illuminate\Support\Facades\Auth;
use Modules\Auth\App\Contracts\User\AuthServiceInterface;
use Modules\Auth\App\Http\Requests\User\LoginRequest;
use Modules\User\App\Http\Requests\User\User\UpdateFcmTokenRequest;
use Modules\User\App\resources\User\User\UserResource;

class AuthController extends Controller
{
    use ApiResponseTrait;

    protected string $guard = 'user-api';

    public function __construct(
        protected AuthServiceInterface $authService
    ) {

        Auth::setDefaultDriver($this->guard);
        // SEC-011 — `refresh` is deliberately outside the auth middleware:
        // the access token is short lived, so renewal must accept a token
        // that is past `exp` but still inside the refresh window, which
        // `auth:<guard>` rejects. The revocation (`tkv`) check that
        // middleware performs is re-applied in AuthService::refreshToken().
        $this->middleware('auth:'.$this->guard)->only(['destroy', 'me', 'setFcmToken', 'deleteAccount']);
    }

    /** User login */
    public function login(LoginRequest $request): JsonResponse
    {
        try {
            $loginData = $this->authService->login($request->only(['identity', 'password']));

            return $this->successResponse([
                'user' => new UserResource($loginData['user']),
                'token' => $loginData['token'],
                'expires_in_minutes' => $loginData['expires_in_minutes'],
                // SEC-011 — clients need the refresh window to tell an
                // expired access token (renew it) apart from a dead
                // session (sign in again).
                'refresh_expires_in_minutes' => $loginData['refresh_expires_in_minutes'],
            ], __('auth::app.user.login.success'), 200);
        } catch (TenantNotResolvable $e) {
            throw $e;
        } catch (Exception $e) {
            return match ($e->getCode()) {
                // API-001 — normalized to 401 across all four guards; Tenant
                // and Vendor already returned 401 for the same failure code.
                401 => $this->errorResponse([], __('auth::app.user.login.invalid_credentials'), 401),
                400 => $this->errorResponse([], __('auth::app.user.login.account_blocked'), 400),
                403 => $this->errorResponse([], __('auth::app.user.login.account_inactive'), 403),
                429 => $this->errorResponse([], __('auth::app.user.login.temporarily_blocked'), 429),
                // SEC-001 — imported accounts must complete password setup.
                428 => $this->errorResponse([], __('auth::app.user.login.password_setup_required'), 428),
                default => $this->errorResponse([], __('basemodule::app.something-went-wrong'), 500),
            };
        }
    }

    /** Logout */
    public function destroy(): JsonResponse
    {
        try {
            $this->authService->logout();

            return $this->messageResponse(__('auth::app.user.logout.success'), true);
        } catch (TenantNotResolvable $e) {
            throw $e;
        } catch (Exception $e) {
            return $this->errorResponse([], __('basemodule::app.something-went-wrong'), 500);
        }
    }

    /** Refresh JWT token */
    public function refresh(): JsonResponse
    {
        try {
            return $this->successResponse(
                $this->authService->refreshToken(),
                __('auth::app.user.token.refresh_success'),
                200
            );
        } catch (TenantNotResolvable $e) {
            throw $e;
        } catch (Exception $e) {
            // SEC-011 — an unusable or revoked token is a 401, not a server
            // fault: the client distinguishes "renew failed, sign in again"
            // from "the backend is broken, retry" purely by status.
            if ($e->getCode() === 401) {
                return $this->errorResponse([], __('auth::app.user.token.refresh_failed'), 401);
            }

            return $this->errorResponse([], __('auth::app.user.token.refresh_failed'), 500);
        }
    }

    /** FCM token update */
    public function setFcmToken(UpdateFcmTokenRequest $request): JsonResponse
    {
        try {
            $updated = $this->authService->setFcmToken($request->validated());

            return $updated
                ? $this->messageResponse(__('auth::app.user.fcm-token.updated-successfully'), true, 201)
                : $this->messageResponse(__('auth::app.user.fcm-token.updated-failed'), false, 400);
        } catch (TenantNotResolvable $e) {
            throw $e;
        } catch (Exception $e) {
            return $this->errorResponse([], __('basemodule::app.something-went-wrong'), 500);
        }
    }

    public function deleteAccount(CloseAccountRequest $request): JsonResponse
    {
        try {
            $user = $request->user($this->guard);
            $deleted = $this->authService->deleteAccount((int) $user->id, (int) $user->token_version, $request->validated('current_password'));

            return $deleted
                ? $this->messageResponse(__('auth::app.user.account.delete-successfully'), true)
                : $this->messageResponse(__('auth::app.user.account.delete-failed'), false, 400);
        } catch (TenantNotResolvable|ValidationException $e) {
            throw $e;
        } catch (Exception $e) {
            return $this->errorResponse([], __('basemodule::app.something-went-wrong'), 500);
        }
    }
}
