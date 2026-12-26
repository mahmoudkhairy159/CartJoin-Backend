<?php

declare(strict_types=1);

namespace Modules\Auth\App\Services\Tenant;

use App\Traits\UploadFileTrait;
use Carbon\Carbon;
use Exception;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Modules\AuditLog\App\Contracts\AuditLogServiceInterface;
use Modules\Auth\App\Contracts\StaffProfileRepositoryInterface;
use Modules\Auth\App\Contracts\Tenant\AuthServiceInterface;
use Modules\Auth\App\Traits\IssuesJwtSessions;
use Modules\Auth\App\Traits\ResolvesTenantAuthContext;
use Modules\Notification\App\Contracts\NotificationPushEndpointRepositoryInterface;
use Modules\Tenant\App\Contracts\MerchantLifecycleWriteInterface;
use Modules\TenantAdmin\App\Contracts\TenantAdminRepositoryInterface;
use Modules\TenantAdmin\App\Contracts\TenantAdminServiceInterface;
use Modules\TenantAdmin\App\Models\TenantAdmin;
use Modules\TenantAdmin\App\Services\TenantStaffPolicy;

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
        private readonly NotificationPushEndpointRepositoryInterface $endpoints,
        private readonly TenantAdminRepositoryInterface $tenantAdminRepository,
        private readonly StaffProfileRepositoryInterface $profiles,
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
            $this->validateTenantAdminForLogin($tenantAdmin, $credentials['password']);
        }

        $authCredentials = [
            'id' => $tenantAdmin?->id ?? 0,
            'password' => $credentials['password'],
        ];

        if (! $jwtToken = auth()->guard($this->guard)->claims(['notification_session' => (string) Str::uuid()])->attempt($authCredentials)) {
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

    public function profile(): TenantAdmin
    {
        return $this->profiles->tenantProfile($this->getAuthenticatedTenantAdmin());
    }

    /** @throws Exception */
    public function updateProfile(array $data): TenantAdmin
    {
        $actor = $this->getAuthenticatedTenantAdmin();

        $updated = DB::transaction(function () use ($data, $actor): TenantAdmin {
            $data = array_intersect_key($data, array_flip(['name', 'username', 'email', 'phone', 'birth_date']));
            if (empty($data['username'])) {
                unset($data['username']);
            }
            $tenantId = (int) $actor->tenant_id;
            $policy = app(TenantStaffPolicy::class);
            $policy->lockTenants($tenantId);
            $tenantAdmin = $this->tenantAdminRepository->lockEligibleStaff($tenantId, $actor->id)
                ?? throw (new ModelNotFoundException)->setModel(TenantAdmin::class, [$actor->id]);
            $policy->assertIdentityChanges($tenantId, $data, $tenantAdmin);

            if (array_key_exists('email', $data) && $data['email'] !== $tenantAdmin->email) {
                $data['email_verified_at'] = null;
                $this->tenantAdminRepository->clearContactCodes($tenantAdmin);
            }
            if (array_key_exists('phone', $data) && $data['phone'] !== $tenantAdmin->phone) {
                $data['phone_verified_at'] = null;
                $this->tenantAdminRepository->clearContactCodes($tenantAdmin);
            }

            if (request()->hasFile('image')) {
                $oldImage = $tenantAdmin->image;
                if ($oldImage !== null) {
                    DB::afterCommit(fn () => $this->deleteFile($oldImage));
                }
                $data['image'] = $this->uploadFile(request()->file('image'), TenantAdmin::FILES_DIRECTORY.'/'.$tenantId);
            }

            $updated = $this->tenantAdminRepository->updateProfile($tenantAdmin, $data);
            if (array_key_exists('email_verified_at', $data) || array_key_exists('phone_verified_at', $data)) {
                app(AuditLogServiceInterface::class)->recordTransactional($tenantId, 'tenant_staff_contact_changed', $updated, [], $tenantAdmin);
            }

            return $updated;
        });

        return $this->profiles->tenantProfile($updated, includeSchedule: true);
    }

    /** @throws Exception */
    public function updatePassword(TenantAdmin $admin, array $data): bool
    {
        return DB::transaction(function () use ($admin, $data): bool {
            $tenantId = (int) $admin->tenant_id;
            app(TenantStaffPolicy::class)->lockTenants($tenantId);
            $current = $this->tenantAdminRepository->lockEligibleStaff($tenantId, $admin->id);
            if ($current === null || ! Hash::check($data['old_password'] ?? '', $current->password)) {
                throw new Exception(__('auth::app.tenant.password.old-password-incorrect'), 401);
            }
            $updated = $this->tenantAdminRepository->updatePassword($current, $data['password']);
            if ($updated) {
                $this->tenantAdminRepository->clearContactCodes($current);
                app(AuditLogServiceInterface::class)->recordTransactional($tenantId, 'tenant_staff_password_changed', $current, [], $current);
            }

            return (bool) $updated;
        });
    }

    public function logout(): void
    {
        $this->endpoints->revoke($this->getAuthenticatedTenantAdmin(), staffSession: $this->endpoints->staffSession($this->guard));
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
        $actor = $this->getAuthenticatedTenantAdmin();
        if ((int) $actor->id !== $id) {
            return false;
        }

        $deleted = app(TenantAdminServiceInterface::class)->deleteOwnAccount($actor);

        if ($deleted) {
            auth()->guard($this->guard)->logout();
        }

        return (bool) $deleted;
    }

    /** @throws Exception */
    private function validateTenantAdminForLogin(TenantAdmin $tenantAdmin, string $password): void
    {
        $locked = $tenantAdmin->last_failed_login_at !== null
            && $tenantAdmin->login_attempts >= self::LOGIN_MAX_ATTEMPTS
            && Carbon::parse($tenantAdmin->last_failed_login_at)->diffInRealMinutes(Carbon::now()) < self::LOGIN_LOCKOUT_MINUTES;

        if (($tenantAdmin->blocked || $tenantAdmin->deleted_by_user_at || $locked) && ! Hash::check($password, $tenantAdmin->password)) {
            throw new Exception(__('auth::app.tenant.login.invalid-credentials'), 401);
        }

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

        if ($locked) {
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
