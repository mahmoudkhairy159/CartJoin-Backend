<?php

declare(strict_types=1);

namespace Modules\Auth\App\Http\Controllers\User;

use App\Exceptions\Tenancy\TenantNotResolvable;
use App\Http\Controllers\Controller;
use App\Traits\ApiResponseTrait;
use Exception;
use Illuminate\Http\JsonResponse;
use Laravel\Socialite\Facades\Socialite;
use Modules\Auth\App\Contracts\User\AuthServiceInterface;
use Modules\Auth\App\Exceptions\SocialSignInRejected;
use Modules\Auth\App\Http\Requests\User\UserSocialLoginRequest;
use Modules\User\App\resources\User\User\UserResource;

class SocialAuthController extends Controller
{
    use ApiResponseTrait;

    public function unavailable(): JsonResponse
    {
        return $this->errorResponse([], __('auth::customer.social_unavailable'), 404)->header('Cache-Control', 'no-store');
    }

    public function __construct(
        protected AuthServiceInterface $authService
    ) {}

    public function socialLogin(UserSocialLoginRequest $request): JsonResponse
    {
        try {
            $loginData = $this->authService->socialLoginOrRegister(
                $request->input('provider'),
                $request->input('provider_token'),
                $request->only(['device_id', 'device_type', 'phone'])
            );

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
        } catch (SocialSignInRejected $e) {
            return $this->errorResponse([], $e->getMessage(), 422);
        } catch (Exception $e) {
            return match ($e->getCode()) {
                422 => $this->operationFailure($e, 422),
                400 => $this->errorResponse([], __('auth::app.user.login.account_blocked'), 400),
                403 => $this->errorResponse([], __('auth::app.user.login.account_inactive'), 403),
                default => $this->errorResponse([], __('basemodule::app.something-went-wrong'), 500),
            };
        }
    }

    public function redirect(string $provider): mixed
    {
        return Socialite::driver($provider)->redirect();
    }

    /**
     * REQ-026-005 — Repository layer compliance.
     *
     * Previously this action queried/created the `User` model directly and
     * issued the JWT inline. All of that now lives in
     * `AuthService::socialCallbackLogin()`, which resolves and persists the
     * user through `UserRepository` — restoring the mandatory
     * Controller→Service→Repository flow. The response envelope is kept on the
     * standard `ApiResponseTrait` shape for consistency with `socialLogin()`.
     */
    public function callback(string $provider): JsonResponse
    {
        try {
            $loginData = $this->authService->socialCallbackLogin($provider);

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
        } catch (SocialSignInRejected $e) {
            return $this->errorResponse([], $e->getMessage(), 422);
        } catch (Exception $e) {
            return match ($e->getCode()) {
                422 => $this->operationFailure($e, 422),
                400 => $this->errorResponse([], __('auth::app.user.login.account_blocked'), 400),
                403 => $this->errorResponse([], __('auth::app.user.login.account_inactive'), 403),
                default => $this->errorResponse([], __('auth::app.user.social.failed'), 401),
            };
        }
    }
}
