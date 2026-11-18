<?php

declare(strict_types=1);

namespace Modules\Auth\App\Services\User;

use App\Contracts\Tenancy\TenantContextInterface;
use App\Enums\Tenancy\Origin;
use App\Enums\Tenancy\Surface;
use App\Exceptions\Tenancy\TenantNotResolvable;
use App\Services\Tenancy\StorefrontTenantResolver;
use App\Support\CoreConfigValue;
use App\Support\PhoneNormalizer;
use Carbon\Carbon;
use Exception;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Laravel\Socialite\Contracts\User as SocialiteUser;
use Laravel\Socialite\Facades\Socialite;
use Modules\Auth\App\Contracts\User\AuthServiceInterface;
use Modules\Auth\App\Traits\IssuesJwtSessions;
use Modules\User\App\Contracts\TenantCustomerServiceInterface;
use Modules\User\App\Models\User;
use Modules\User\App\Repositories\UserRepository;
use PHPOpenSourceSaver\JWTAuth\Facades\JWTAuth;

class AuthService implements AuthServiceInterface
{
    use IssuesJwtSessions;

    /**
     * REQ-026-003 — shared brute-force lockout threshold across every guard.
     * Kept as a named constant so the threshold is the single source of truth.
     * Uses the existing `users.login_attempts` / `last_failed_login_at` /
     * `blocked` columns.
     */
    public const LOGIN_MAX_ATTEMPTS = 5;

    /** Cool-down window after hitting {@see LOGIN_MAX_ATTEMPTS} (matches lang copy). */
    public const LOGIN_LOCKOUT_MINUTES = 2;

    private string $guard = 'user-api';

    public function __construct(
        private readonly UserRepository $userRepository,
        private readonly StorefrontTenantResolver $tenantResolver
    ) {}

    /**
     * Authenticate a user and return token data.
     *
     * Resolve a trusted storefront independently of the global identity.
     * The signup origin is attribution only. Local relationship restrictions
     * are checked before issuing a global customer identity token.
     *
     * @throws Exception
     */
    public function login(array $credentials): array
    {
        try {
            $tenant = $this->tenantResolver->resolveTenant(request());
        } catch (TenantNotResolvable) {
            throw new Exception(__('auth::app.user.login.invalid_credentials'), 401);
        }

        $user = $this->verifyCredentials($credentials);
        app(TenantContextInterface::class)->run($tenant, Surface::CUSTOMER, Origin::STOREFRONT_ADDRESS,
            fn () => app(TenantCustomerServiceInterface::class)->ensureRelationship($user));
        $user->load('tenant');

        return $this->issueSession($user);
    }

    public function loginToPlatform(#[\SensitiveParameter] array $credentials): array
    {
        return $this->issueSession($this->verifyCredentials($credentials));
    }

    private function verifyCredentials(#[\SensitiveParameter] array $credentials): User
    {
        $identity = (string) ($credentials['identity'] ?? '');
        $normalizedPhone = PhoneNormalizer::normalizePhone($identity);
        $phoneLoginEnabled = CoreConfigValue::bool('auth_user_phone_login_enabled', (bool) config('user_auth.user.phone_login_enabled', true));
        $dualLoginEnabled = CoreConfigValue::bool('auth_user_dual_login_enabled', (bool) config('user_auth.user.dual_login_enabled', true));

        $lookupIdentity = $normalizedPhone ?? $identity;
        $user = $this->userRepository->findByIdentity($lookupIdentity);

        if ($user) {
            $this->validateUserForLogin($user);
        }

        if (! $user || $user->is_guest) {
            throw new Exception(__('auth::app.user.login.invalid_credentials'), 401);
        }

        if (($phoneLoginEnabled && ! $dualLoginEnabled && $normalizedPhone === null) || (! $phoneLoginEnabled && $normalizedPhone !== null)) {
            throw new Exception(__('auth::app.user.login.invalid_credentials'), 401);
        }

        if (! Hash::check((string) $credentials['password'], (string) $user->password)) {
            $this->handleFailedLogin($user);
            throw new Exception(__('auth::app.user.login.invalid_credentials'), 401);
        }
        if (! $user->is_active) {
            throw new Exception(__('auth::app.user.login.account_inactive'), 403);
        }
        if ($user->must_change_password) {
            throw new Exception(__('auth::app.user.login.password_setup_required'), 428);
        }

        return $user;
    }

    private function issueSession(User $user): array
    {
        $jwtToken = Auth::guard($this->guard)->login($user);

        // Persist success-side counters only after every post-auth gate
        // passes — otherwise a 403/428 rejection would wipe failed-attempt
        // history and stamp last_login_at for a session that was never
        // granted.
        $user->last_login_at = now();
        $user->login_attempts = 0;
        $user->last_failed_login_at = null;
        $user->save();

        return [
            'user' => $user,
            'token' => $jwtToken,
            'expires_in_minutes' => $this->accessTokenMinutes(),
            'refresh_expires_in_minutes' => $this->refreshWindowMinutes(),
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

    /**
     * SEC-011 — accepts a token past `exp` but inside the refresh window, and
     * re-checks the `tkv` revocation stamp that `auth:user-api` would have
     * enforced had this route still been behind it.
     */
    public function refreshToken(): array
    {
        return $this->refreshSession('user-api');
    }

    /**
     * SEC-002 / BUG-002 — Authenticate or register a user via an OAuth
     * provider token. Delegates identity resolution and eligibility to
     * {@see completeSocialAuth()} so both social entry points (token and
     * redirect/callback) share one policy.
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

        return $this->completeSocialAuth($provider, $socialUser);
    }

    /**
     * SEC-002 / BUG-002 — Complete an OAuth redirect flow. See
     * {@see completeSocialAuth()} for the shared identity/eligibility policy.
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

        return $this->completeSocialAuth($provider, $socialUser);
    }

    /**
     * SEC-002 — single tenant-aware, status-checked social identity/token
     * policy shared by both social entry points:
     *
     *   1. Resolve a trusted storefront tenant from the request (header or
     *      subdomain) — never from provider/body input.
     *   2. Resolve by an already-linked (provider, provider_id) identity
     *      first, scoped to that tenant.
     *   3. Otherwise require a non-empty provider email and match an
     *      existing tenant customer by exact email — never a null/empty
     *      email, which previously selected an arbitrary row.
     *   4. Otherwise create a new tenant-owned customer with every required
     *      ownership field, and link the provider identity, atomically.
     *   5. Apply the same blocked/deleted/active eligibility policy password
     *      login enforces, before issuing a token.
     *
     * @throws Exception
     */
    private function completeSocialAuth(string $provider, SocialiteUser $socialUser): array
    {
        $tenant = $this->tenantResolver->resolveTenant(request());
        $tenantId = (int) $tenant->getKey();

        $email = trim((string) $socialUser->getEmail()) ?: null;

        if ($email === null) {
            throw new Exception(__('auth::app.user.social.email_required'), 422);
        }

        $user = DB::transaction(function () use ($provider, $socialUser, $tenantId, $email) {
            $user = $this->userRepository->findByProviderIdentity($provider, (string) $socialUser->getId(), $tenantId);
            if (! $user && $this->userRepository->findByEmailAndTenant($email, $tenantId)) {
                throw new Exception('Sign in to the existing account before linking a new provider.', 422);
            }

            if (! $user) {
                $user = $this->userRepository->createOne([
                    'tenant_id' => $tenantId,
                    'name' => $socialUser->getName() ?? $socialUser->getNickname() ?? $email,
                    'email' => $email,
                    'verified_at' => now(),
                    'password' => Str::random(24),
                    'is_active' => 1,
                ]);
            }

            // SEC-003 — the provider bearer token is never persisted; nothing
            // in this codebase makes later provider API calls with it.
            $user->authProviders()->updateOrCreate(
                ['provider' => $provider, 'provider_id' => (string) $socialUser->getId()],
                [
                    'provider_email' => $email,
                    'provider_avatar' => $socialUser->getAvatar(),
                ]
            );

            return $user;
        });

        $this->assertSocialUserEligible($user);

        app(TenantContextInterface::class)->run($tenant, Surface::CUSTOMER, Origin::STOREFRONT_ADDRESS,
            fn () => app(TenantCustomerServiceInterface::class)->ensureRelationship($user));
        $jwtToken = JWTAuth::fromUser($user);

        return [
            'user' => $user,
            'token' => $jwtToken,
            'expires_in_minutes' => $this->accessTokenMinutes(),
            'refresh_expires_in_minutes' => $this->refreshWindowMinutes(),
        ];
    }

    /**
     * SEC-002 — same blocked/deleted/active eligibility policy as password
     * login (`validateUserForLogin()` + the active check in
     * `validateUserStatus()`), applied before a social token is ever issued.
     * No guard session exists yet at this point, so there is nothing to log
     * out — unlike `validateUserStatus()`, this only throws.
     *
     * @throws Exception
     */
    private function assertSocialUserEligible(User $user): void
    {
        if ($user->blocked) {
            throw new Exception(__('auth::app.user.login.account_blocked'), 400);
        }

        if ($user->deleted_by_user_at) {
            throw new Exception(__('auth::app.user.account.deleted-message'), 400);
        }

        if (! $user->is_active) {
            throw new Exception(__('auth::app.user.login.account_inactive'), 403);
        }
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

        // REQ-026-003 — temporary lockout after consecutive failures. Does not
        // set `blocked`; that flag remains a permanent admin/security action.
        if (! $user->last_failed_login_at) {
            return;
        }

        if ($user->login_attempts < self::LOGIN_MAX_ATTEMPTS) {
            return;
        }

        $lastFailedLogin = Carbon::parse($user->last_failed_login_at);

        if ($lastFailedLogin->diffInRealMinutes(Carbon::now()) < self::LOGIN_LOCKOUT_MINUTES) {
            throw new Exception(__('auth::app.user.login.temporarily_blocked'), 429);
        }

        $user->login_attempts = 0;
        $user->last_failed_login_at = null;
        $user->save();
    }

    /**
     * Increment the failed-attempt counter for a temporary cool-down lockout.
     * Does not set `blocked` — that flag is reserved for permanent admin action.
     */
    private function handleFailedLogin(?User $user): void
    {
        if (! $user) {
            return;
        }

        $user->increment('login_attempts');
        $user->last_failed_login_at = now();
        $user->save();
    }

    /** @throws Exception */
    private function validateUserStatus(User $user): void
    {
        if ($user->blocked) {
            Auth::guard($this->guard)->logout();
            throw new Exception(__('auth::app.user.login.account_blocked'), 400);
        }

        if (! $user->is_active) {
            Auth::guard($this->guard)->logout();
            throw new Exception(__('auth::app.user.login.account_inactive'), 403);
        }
    }
}
