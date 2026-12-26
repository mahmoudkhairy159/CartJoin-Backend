<?php

declare(strict_types=1);

namespace Modules\Auth\App\Services\User;

use App\Contracts\Tenancy\TenantContextInterface;
use App\Enums\Tenancy\Origin;
use App\Enums\Tenancy\Surface;
use App\Exceptions\Tenancy\TenantNotResolvable;
use App\Services\Tenancy\StorefrontTenantResolver;
use App\Support\PhoneNormalizer;
use Carbon\Carbon;
use Exception;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Laravel\Socialite\Contracts\User as SocialiteUser;
use Laravel\Socialite\Facades\Socialite;
use Modules\AuditLog\App\Contracts\AuditLogServiceInterface;
use Modules\Auth\App\Contracts\LoginStateRepositoryInterface;
use Modules\Auth\App\Contracts\User\AuthServiceInterface;
use Modules\Auth\App\Traits\IssuesJwtSessions;
use Modules\Notification\App\Contracts\NotificationPushEndpointRepositoryInterface;
use Modules\User\App\Contracts\CustomerSessionRepositoryInterface;
use Modules\User\App\Contracts\TenantCustomerServiceInterface;
use Modules\User\App\Contracts\UserRepositoryInterface;
use Modules\User\App\Enums\CustomerSessionSurface;
use Modules\User\App\Events\UserRegistered;
use Modules\User\App\Models\User;
use Modules\Webhook\App\Contracts\WebhookPublicationInterface;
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
        private readonly NotificationPushEndpointRepositoryInterface $endpoints,
        private readonly LoginStateRepositoryInterface $loginState,
        private readonly UserRepositoryInterface $userRepository,
        private readonly StorefrontTenantResolver $tenantResolver,
        private readonly CustomerSessionRepositoryInterface $sessions,
        private readonly CustomerAuthPolicy $policy,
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
        $this->userRepository->loadOriginTenant($user);

        return $this->issueSession($user, CustomerSessionSurface::Storefront);
    }

    public function loginToPlatform(#[\SensitiveParameter] array $credentials): array
    {
        return $this->issueSession($this->verifyCredentials($credentials), CustomerSessionSurface::Platform);
    }

    private function verifyCredentials(#[\SensitiveParameter] array $credentials): User
    {
        $identity = (string) ($credentials['identity'] ?? '');
        $normalizedPhone = PhoneNormalizer::normalizePhone($identity);

        $lookupIdentity = $normalizedPhone ?? $identity;
        $user = $this->userRepository->findByIdentity($lookupIdentity);

        if ($user) {
            $this->validateUserForLogin($user);
        }

        if (! $user || $user->is_guest) {
            throw new Exception(__('auth::app.user.login.invalid_credentials'), 401);
        }

        if (! $this->policy->allowsIdentity($normalizedPhone !== null)) {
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

    private function issueSession(User $user, CustomerSessionSurface $surface): array
    {
        $jwtToken = DB::transaction(function () use ($user, $surface): string {
            $locked = $this->userRepository->lockCentralCustomer((int) $user->id);
            if (! $locked || ! $locked->is_active || $locked->must_change_password || $locked->token_version !== $user->token_version) {
                throw new Exception(__('auth::app.user.login.invalid_credentials'), 401);
            }
            $this->validateUserForLogin($locked);
            $identifier = $this->sessions->start($locked, $surface, max($this->accessTokenMinutes(), $this->refreshWindowMinutes()));
            $this->loginState->recordSuccess($locked);
            // Retain the loaded origin tenant while reflecting the row used for the session.
            $user->setRawAttributes($locked->getAttributes(), true);

            $guard = Auth::guard($this->guard);
            try {
                return $guard->claims(['cjs' => $identifier])->login($user);
            } finally {
                $guard->claims([]);
            }
        }, 3);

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
        $guard = Auth::guard($this->guard);
        if ($user = $guard->user()) {
            $identifier = $this->currentSessionIdentifier();
            if ($identifier !== null) {
                DB::transaction(fn () => $this->sessions->revokeByIdentifier($user, $identifier), 3);
            } else {
                $this->endpoints->revoke($user);
            }
        }
        $guard->logout();
    }

    public function sessions(User $user, int $page = 1): LengthAwarePaginator
    {
        return $this->sessions->listForUser($user, $this->currentSessionIdentifier(), $page);
    }

    public function revokeSession(User $user, int $sessionId): bool
    {
        return DB::transaction(function () use ($user, $sessionId): bool {
            $session = $this->sessions->findOwnedForUpdate($user, $sessionId);
            $identifier = $this->currentSessionIdentifier();
            if ($session->revoked_at === null) {
                $this->sessions->revoke($user, $session);
                app(AuditLogServiceInterface::class)->recordTransactional(null, 'customer.session_revoked', $session, [], $user);
            }

            return $identifier !== null && hash_equals($session->session_hash, hash('sha256', $identifier));
        }, 3);
    }

    private function currentSessionIdentifier(): ?string
    {
        $identifier = Auth::guard($this->guard)->payload()->get('cjs');

        return is_string($identifier) ? $identifier : null;
    }

    public function logoutEverywhere(int $userId, int $tokenVersion): void
    {
        DB::transaction(function () use ($userId, $tokenVersion): void {
            $user = $this->userRepository->lockCentralCustomer($userId);
            abort_unless($user && ! $user->is_guest && $user->token_version === $tokenVersion, 401);

            $this->userRepository->saveSecurityChanges($user, ['token_version' => $tokenVersion + 1]);
            app(AuditLogServiceInterface::class)->recordTransactional(null, 'customer.sessions_revoked', $user, [], $user);
        }, 3);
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
     * REQ-026-005 — every model read/write now goes through `UserRepositoryInterface`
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
                if (! $user instanceof User) {
                    throw new \RuntimeException('Social customer was not saved.');
                }
                app(WebhookPublicationInterface::class)
                    ->record(new UserRegistered($user));
            }

            // SEC-003 — the provider bearer token is never persisted; nothing
            // in this codebase makes later provider API calls with it.
            $this->userRepository->saveProviderIdentity($user, $provider, (string) $socialUser->getId(), $email, $socialUser->getAvatar());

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
        if ($user->must_change_password) {
            throw new Exception(__('auth::app.user.login.password_setup_required'), 428);
        }
    }

    public function setFcmToken(array $data): mixed
    {
        $actor = $this->getAuthenticatedUser();
        $identifier = $this->currentSessionIdentifier();

        return DB::transaction(function () use ($data, $actor, $identifier): mixed {
            $user = $this->userRepository->lockCentralCustomer((int) $actor->id);
            abort_unless($user && $user->token_version === $actor->token_version, 401);
            $session = $identifier === null ? null : $this->sessions->lockByIdentifier($user, $identifier);
            abort_if($identifier !== null && $session === null, 401);

            return $this->userRepository->setFcmToken($data, $session?->id);
        }, 3);
    }

    public function deleteAccount(int $id, int $tokenVersion, #[\SensitiveParameter] string $password): bool
    {
        return DB::transaction(function () use ($id, $tokenVersion, $password): bool {
            $user = $this->userRepository->lockCentralCustomer($id);
            if (! $user || $user->is_guest || ! $user->is_active || $user->blocked
                || $user->token_version !== $tokenVersion) {
                return false;
            }
            if (! Hash::check($password, $user->password)) {
                throw ValidationException::withMessages(['current_password' => __('validation.current_password')]);
            }

            $this->userRepository->saveSecurityChanges($user, ['deleted_by_user_at' => now(), 'token_version' => $tokenVersion + 1]);
            app(AuditLogServiceInterface::class)->recordTransactional(null, 'customer.account_closed', $user, [], $user);

            return true;
        }, 3);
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

        $this->loginState->clearFailures($user);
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

        $this->loginState->recordFailure($user);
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
