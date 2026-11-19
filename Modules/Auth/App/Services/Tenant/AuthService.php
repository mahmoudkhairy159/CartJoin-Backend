<?php

declare(strict_types=1);

namespace Modules\Auth\App\Services\Tenant;

use App\Traits\UploadFileTrait;
use Carbon\Carbon;
use Exception;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Modules\Auth\App\Contracts\Tenant\AuthServiceInterface;
use Modules\Auth\App\Traits\IssuesJwtSessions;
use Modules\Auth\App\Traits\ResolvesTenantAuthContext;
use Modules\Tenant\App\Contracts\MerchantLifecycleWriteInterface;
use Modules\TenantAdmin\App\Models\TenantAdmin;
use Modules\TenantAdmin\App\Repositories\TenantAdminRepository;

class AuthService implements AuthServiceInterface
{
    use IssuesJwtSessions;
    use ResolvesTenantAuthContext;
    use UploadFileTrait;

    /**
     * REQ-026-003 — shared brute-force lockout threshold across every guard.
     * Kept as a named constant so the threshold is the single source of truth.
     */
    public const LOGIN_MAX_ATTEMPTS = 5;

    /** Cool-down window after hitting {@see LOGIN_MAX_ATTEMPTS} (matches lang copy). */
    public const LOGIN_LOCKOUT_MINUTES = 2;

    public function __construct(
        private readonly TenantAdminRepository $tenantAdminRepository,
        private readonly string $guard = 'tenant-api'
    ) {}

    /** @throws Exception */
    public function login(array $credentials): array
    {
        // TENANCY-001 — resolve a trusted tenant workspace before touching
        // identity at all; every lookup below is scoped to it.
        $tenant = $this->resolveTenantAuthContext();

        $tenantAdmin = $this->tenantAdminRepository->findByIdentity($credentials['identity'], (int) $tenant->getKey());

        if ($tenantAdmin) {
            $this->validateTenantAdminForLogin($tenantAdmin);
        }

        $authCredentials = [
            'id' => $tenantAdmin?->id ?? 0,
            'password' => $credentials['password'],
        ];

        if (! $jwtToken = auth()->guard($this->guard)->attempt($authCredentials)) {
            $this->handleFailedLogin($tenantAdmin);

            throw new Exception(__('auth::app.tenant.login.invalid-credentials'), 401);
        }

        if ($tenantAdmin->blocked) {
            auth()->guard($this->guard)->logout();
            throw new Exception(__('auth::app.tenant.login.account-blocked'), 400);
        }

        if (! $tenantAdmin->is_active) {
            auth()->guard($this->guard)->logout();
            throw new Exception(__('auth::app.tenant.login.account-inactive'), 403);
        }

        // Persist success-side counters only after every post-auth gate
        // passes — otherwise a 400/403 rejection would wipe failed-attempt
        // history and stamp last_login_at for a session that was never
        // granted.
        try {
            DB::transaction(function () use ($tenantAdmin): void {
                $tenantAdmin->update([
                    'last_login_at' => now(),
                    'login_attempts' => 0,
                    'last_failed_login_at' => null,
                ]);
                app(MerchantLifecycleWriteInterface::class)
                    ->ownerAccess((int) $tenantAdmin->tenant_id, (int) $tenantAdmin->id);
            });
        } catch (\Throwable $error) {
            auth()->guard($this->guard)->logout();
            throw $error;
        }

        return [
            'tenant_admin' => $tenantAdmin,
            'token' => $jwtToken,
            'expires_in_minutes' => $this->accessTokenMinutes(),
            'refresh_expires_in_minutes' => $this->refreshWindowMinutes(),
        ];
    }

    public function getAuthenticatedTenantAdmin(): TenantAdmin
    {
        return auth($this->guard)->user();
    }

    /** @throws Exception */
    public function updateProfile(array $data): TenantAdmin
    {
        $tenantAdmin = $this->getAuthenticatedTenantAdmin();

        if (! isset($data['password']) || ! $data['password']) {
            unset($data['password']);
        }

        if (isset($data['blocked']) && $data['blocked'] == 0) {
            $data['login_attempts'] = 0;
        }

        if (request()->hasFile('image')) {
            if ($tenantAdmin->image) {
                $this->deleteFile($tenantAdmin->image);
            }
            $data['image'] = $this->uploadFile(
                request()->file('image'),
                TenantAdmin::FILES_DIRECTORY
            );
        }

        return $this->tenantAdminRepository->update($data, $tenantAdmin->id);
    }

    /** @throws Exception */
    public function updatePassword(TenantAdmin $admin, array $data): bool
    {
        if (isset($data['old_password']) && ! Hash::check($data['old_password'], $admin->password)) {
            throw new Exception(__('auth::app.tenant.password.old-password-incorrect'), 401);
        }

        return (bool) $this->tenantAdminRepository->updatePassword($admin, $data['password']);
    }

    public function logout(): void
    {
        auth()->guard($this->guard)->logout();
    }

    /**
     * SEC-011 — accepts a token past `exp` but inside the refresh window, and
     * re-checks the `tkv` revocation stamp that `auth:tenant-api` would have
     * enforced had this route still been behind it.
     */
    public function refreshToken(): array
    {
        return $this->refreshSession($this->guard);
    }

    public function setFcmToken(array $data): mixed
    {
        return $this->tenantAdminRepository->setTenantAdminFcmToken($data);
    }

    public function deleteAccount(int $id): bool
    {
        $deleted = $this->tenantAdminRepository->deleteTenantAdminAccount($id);

        if ($deleted) {
            auth()->guard($this->guard)->logout();
        }

        return (bool) $deleted;
    }

    /** @throws Exception */
    private function validateTenantAdminForLogin(TenantAdmin $tenantAdmin): void
    {
        if ($tenantAdmin->blocked) {
            throw new Exception(__('auth::app.tenant.login.account-blocked'), 400);
        }

        if ($tenantAdmin->deleted_by_user_at) {
            throw new Exception(__('auth::app.tenant.account.delete-message'), 400);
        }

        if (! $tenantAdmin->last_failed_login_at) {
            return;
        }

        if ($tenantAdmin->login_attempts < self::LOGIN_MAX_ATTEMPTS) {
            return;
        }

        $lastFailedLogin = Carbon::parse($tenantAdmin->last_failed_login_at);

        if ($lastFailedLogin->diffInRealMinutes(Carbon::now()) < self::LOGIN_LOCKOUT_MINUTES) {
            throw new Exception(__('auth::app.tenant.login.account-temporarily-blocked'), 429);
        }

        $tenantAdmin->login_attempts = 0;
        $tenantAdmin->last_failed_login_at = null;
        $tenantAdmin->save();
    }

    /**
     * Increment the failed-attempt counter for a temporary cool-down lockout.
     * Does not set `blocked` — that flag is reserved for permanent admin action.
     */
    private function handleFailedLogin(?TenantAdmin $tenantAdmin): void
    {
        if (! $tenantAdmin) {
            return;
        }

        $tenantAdmin->increment('login_attempts');
        $tenantAdmin->last_failed_login_at = now();
        $tenantAdmin->save();
    }
}
