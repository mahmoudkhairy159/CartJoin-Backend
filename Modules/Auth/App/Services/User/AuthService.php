<?php

declare(strict_types=1);

namespace Modules\Auth\App\Services\User;

use App\Support\PhoneNormalizer;
use Carbon\Carbon;
use Exception;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Laravel\Socialite\Facades\Socialite;
use Modules\Auth\App\Contracts\User\AuthServiceInterface;
use Modules\User\App\Models\User;
use Modules\User\App\Repositories\UserRepository;
use PHPOpenSourceSaver\JWTAuth\Facades\JWTAuth;

class AuthService implements AuthServiceInterface
{
    /**
     * REQ-026-003 — shared brute-force lockout threshold, normalized across
     * every guard to the stricter 3-attempt value (Admin/Vendor previously
     * locked at 5; Tenant already used 3; this guard — the customer guard —
     * previously had NO lockout at all). Kept as a named constant so the
     * threshold is the single source of truth. Uses the existing
     * `users.login_attempts` / `last_failed_login_at` / `blocked` columns.
     */
    public const LOGIN_MAX_ATTEMPTS = 3;

    private string $guard = 'user-api';

    public function __construct(
        private readonly UserRepository $userRepository
    ) {}

    /**
     * Authenticate a user and return token data.
     *
     * @throws Exception
     */
    public function login(array $credentials): array
    {
        $identity = (string) ($credentials['identity'] ?? '');
        $normalizedPhone = PhoneNormalizer::normalizePhone($identity);
        $phoneLoginEnabled = (bool) config('user_auth.user.phone_login_enabled', true);
        $dualLoginEnabled = (bool) config('user_auth.user.dual_login_enabled', true);

        $lookupIdentity = $normalizedPhone ?? $identity;
        $user = $this->userRepository->findByIdentity($lookupIdentity);

        if ($user) {
            $this->validateUserForLogin($user);
            $user->load('tenant');
        }

        if (! $user) {
            throw new Exception(__('auth::app.user.login.invalid_credentials'), 401);
        }

        if ($phoneLoginEnabled && ! $dualLoginEnabled && $normalizedPhone === null) {
            throw new Exception(__('auth::app.user.login.invalid_credentials'), 401);
        }

        $authCredentials = ['password' => $credentials['password']];

        if ($phoneLoginEnabled && $normalizedPhone !== null) {
            $authCredentials['phone'] = $normalizedPhone;
        } else {
            $authCredentials['email'] = $user->email;
        }

        if (! $jwtToken = Auth::guard($this->guard)->attempt($authCredentials)) {
            $this->handleFailedLogin($user);
            throw new Exception(__('auth::app.user.login.invalid_credentials'), 401);
        }

        $user->last_login_at = now();
        $user->login_attempts = 0;
        $user->last_failed_login_at = null;
        $user->save();

        $this->validateUserStatus($user);

        return [
            'user' => $user,
            'token' => $jwtToken,
            'expires_in_minutes' => Auth::factory()->getTTL(),
        ];
    }

    public function getAuthenticatedUser(): User
    {
        return Auth::guard($this->guard)->user();
    }

    public function logout(): void
    {
        auth()->guard($this->guard)->logout();
    }

    public function refreshToken(): array
    {
        return [
            'token' => Auth::refresh(),
            'expires_in_minutes' => Auth::factory()->getTTL(),
        ];
    }

    /**
     * Authenticate or register a user via an OAuth provider token.
     *
     * @throws Exception
     */
    public function socialLoginOrRegister(string $provider, string $providerToken, array $deviceData = []): array
    {
        try {
            $socialUser = Socialite::driver($provider)->stateless()->userFromToken($providerToken);
        } catch (Exception $e) {
            throw new Exception(__('auth::app.user.social.invalid_token'), 422, $e);
        }

        $user = $this->userRepository->where('email', $socialUser->getEmail())->first();

        if (! $user) {
            $user = $this->userRepository->createOne([
                'name' => $socialUser->getName() ?? $socialUser->getNickname(),
                'email' => $socialUser->getEmail(),
                'email_verified_at' => now(),
                'password' => Str::random(16),
                'avatar' => $socialUser->getAvatar(),
                'is_active' => 1,
            ]);
        }

        $user->authProviders()->updateOrCreate(
            ['provider' => $provider, 'provider_id' => $socialUser->getId()],
            [
                'provider_email' => $socialUser->getEmail(),
                'provider_token' => $socialUser->token,
                'provider_avatar' => $socialUser->getAvatar(),
            ]
        );

        $jwtToken = JWTAuth::fromUser($user);

        return [
            'user' => $user,
            'token' => $jwtToken,
            'expires_in_minutes' => Auth::factory()->getTTL(),
        ];
    }

    /**
     * Complete an OAuth redirect flow: resolve the provider user from the
     * authorization code, find-or-create the local user via the repository,
     * link the provider identity, and issue a JWT.
     *
     * REQ-026-005 — every model read/write now goes through `UserRepository`
     * (previously `SocialAuthController::callback()` queried and created the
     * `User` model directly, violating the Controller→Service→Repository flow).
     *
     * @throws Exception
     */
    public function socialCallbackLogin(string $provider): array
    {
        try {
            $socialUser = Socialite::driver($provider)->stateless()->user();
        } catch (Exception $e) {
            throw new Exception(__('auth::app.user.social.invalid_token'), 422, $e);
        }

        $user = $this->userRepository->where('email', $socialUser->getEmail())->first();

        if (! $user) {
            $user = $this->userRepository->createOne([
                'name' => $socialUser->getName() ?? $socialUser->getNickname(),
                'email' => $socialUser->getEmail(),
                'email_verified_at' => now(),
                'password' => Str::random(16),
            ]);
        }

        $user->authProviders()->updateOrCreate(
            ['provider' => $provider, 'provider_id' => $socialUser->getId()],
            [
                'provider_email' => $socialUser->getEmail(),
                'provider_token' => $socialUser->token,
                'provider_avatar' => $socialUser->getAvatar(),
            ]
        );

        $jwtToken = JWTAuth::fromUser($user);

        return [
            'user' => $user,
            'token' => $jwtToken,
            'expires_in_minutes' => Auth::factory()->getTTL(),
        ];
    }

    public function setFcmToken(array $data): mixed
    {
        return $this->userRepository->setFcmToken($data);
    }

    public function deleteAccount(int $id): bool
    {
        $user = $this->userRepository->find($id);

        if (! $user) {
            return false;
        }

        $user->update(['deleted_by_user_at' => now()]);
        auth()->guard($this->guard)->logout();

        return true;
    }

    /** @throws Exception */
    private function validateUserForLogin(User $user): void
    {
        if ($user->blocked) {
            throw new Exception(__('auth::app.user.login.account_blocked'), 400);
        }

        if ($user->deleted_by_user_at) {
            throw new Exception(__('auth::app.user.account.deleted-message'), 400);
        }

        // REQ-026-003 — temporary lockout window after the shared threshold of
        // consecutive failures. Mirrors the other three guards' behavior so
        // every customer account now has the same brute-force protection.
        if ($user->last_failed_login_at) {
            $lastFailedLogin = Carbon::parse($user->last_failed_login_at);

            if (
                $user->login_attempts >= self::LOGIN_MAX_ATTEMPTS &&
                $lastFailedLogin->diffInRealMinutes(Carbon::now()) < 5
            ) {
                throw new Exception(__('auth::app.user.login.temporarily_blocked'), 429);
            }
        }
    }

    /**
     * Increment the failed-attempt counter and block the account once the
     * shared threshold (REQ-026-003) is reached. Previously this method only
     * incremented the counter without ever blocking — the customer guard was
     * the only one of the four without any brute-force lockout.
     */
    private function handleFailedLogin(?User $user): void
    {
        if (! $user) {
            return;
        }

        $user->increment('login_attempts');
        $user->last_failed_login_at = now();

        if ($user->login_attempts >= self::LOGIN_MAX_ATTEMPTS) {
            $user->blocked = 1;
        }

        $user->save();
    }

    /** @throws Exception */
    private function validateUserStatus(User $user): void
    {
        if ($user->blocked) {
            Auth::guard($this->guard)->logout();
            throw new Exception(__('auth::app.user.login.account_blocked'), 400);
        }

        if (! $user->is_active && $user->phone_verified_at) {
            Auth::guard($this->guard)->logout();
            throw new Exception(__('auth::app.user.login.account_inactive'), 403);
        }
    }
}
