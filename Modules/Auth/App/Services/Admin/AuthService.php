<?php

declare(strict_types=1);

namespace Modules\Auth\App\Services\Admin;

use Carbon\Carbon;
use Exception;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Modules\AuditLog\App\Contracts\AuditLogServiceInterface;
use Modules\Admin\App\Models\Admin;
use Modules\Admin\App\Repositories\AdminRepository;
use Modules\Auth\App\Contracts\Admin\AuthServiceInterface;
use Modules\Auth\App\Traits\IssuesJwtSessions;
use Modules\Notification\App\Repositories\NotificationPushEndpointRepository;

class AuthService implements AuthServiceInterface
{
    use IssuesJwtSessions;

    /**
     * REQ-026-003 — shared brute-force lockout threshold across every guard.
     * Kept as a named constant so the threshold is the single source of truth.
     */
    public const LOGIN_MAX_ATTEMPTS = 5;

    /** Cool-down window after hitting {@see LOGIN_MAX_ATTEMPTS} (matches lang copy). */
    public const LOGIN_LOCKOUT_MINUTES = 2;

    public function __construct(
        private readonly AdminRepository $adminRepository,
        private readonly string $guard = 'admin-api'
    ) {}

    /**
     * @throws Exception
     */
    public function login(array $credentials): array
    {
        $admin = $this->adminRepository->findByIdentity($credentials['identity']);

        if ($admin) {
            $this->validateAdminForLogin($admin);
        }

        $authCredentials = [
            'id' => $admin?->id ?? 0,
            'password' => $credentials['password'],
        ];

        if (! $jwtToken = Auth::guard($this->guard)->claims(['notification_session' => (string) Str::uuid()])->attempt($authCredentials)) {
            $this->handleFailedLogin($admin);
            if ($admin !== null) {
                app(AuditLogServiceInterface::class)->record('platform-admin.sign-in-rejected', $admin);
            }
            throw new Exception(__('auth::app.admin.login.invalid_identity_or_password'), 401);
        }

        $this->validateAdminIsActive($admin);

        $admin->last_login_at = now();
        $admin->login_attempts = 0;
        $admin->last_failed_login_at = null;
        $admin->save();

        app(AuditLogServiceInterface::class)->record('platform-admin.signed-in', $admin, actor: $admin);

        return [
            'admin' => $admin,
            'token' => $jwtToken,
            'expires_in_minutes' => $this->accessTokenMinutes(),
            'refresh_expires_in_minutes' => $this->refreshWindowMinutes(),
        ];
    }

    public function getAuthenticatedAdmin(): Admin
    {
        return Auth::guard($this->guard)->user();
    }

    /**
     * @throws Exception
     */
    public function updateProfile(array $data): Admin
    {
        $admin = $this->getAuthenticatedAdmin();
        $data['updated_by'] = $admin->id;

        if (! isset($data['password']) || ! $data['password']) {
            unset($data['password']);
        }

        if (isset($data['blocked']) && $data['blocked'] == 0) {
            $data['login_attempts'] = 0;
        }

        $this->adminRepository->updateOne($data, $admin->id);

        return $this->adminRepository->find($admin->id);
    }

    public function logout(): void
    {
        $endpoints = app(NotificationPushEndpointRepository::class);
        $endpoints->revoke($this->getAuthenticatedAdmin(), staffSession: $endpoints->staffSession($this->guard));
        Auth::guard($this->guard)->logout();
    }

    /**
     * Change the authenticated admin's password (requires old password).
     *
     * @throws Exception
     */
    public function updatePassword(Admin $admin, array $data): bool
    {
        if (isset($data['old_password']) && ! Hash::check($data['old_password'], $admin->password)) {
            throw new Exception(__('auth::app.admin.password.old-password-incorrect'), 401);
        }

        return \Illuminate\Support\Facades\DB::transaction(function () use ($admin, $data): bool {
            $updated = (bool) $this->adminRepository->updatePassword($admin->id, $data['password']);
            if ($updated) {
                app(AuditLogServiceInterface::class)->recordTransactional(null, 'platform-admin.password-changed', $admin, actor: $admin);
            }

            return $updated;
        });
    }

    /**
     * SEC-011 — accepts a token past `exp` but inside the refresh window, and
     * re-checks the `tkv` revocation stamp that `auth:admin-api` would have
     * enforced had this route still been behind it.
     */
    public function refreshToken(): array
    {
        return $this->refreshSession($this->guard);
    }

    public function setFcmToken(array $data): mixed
    {
        return $this->adminRepository->setFcmToken($data);
    }

    public function getFcmToken(): array
    {
        return $this->adminRepository->getFcmToken();
    }

    /**
     * Deactivate (delete) the admin account and revoke the session.
     */
    public function deleteAccount(int $id): bool
    {
        $deactivated = $this->adminRepository->deactivateAdmin($id);

        if ($deactivated) {
            Auth::guard($this->guard)->logout();
        }

        return $deactivated;
    }

    /** @throws Exception */
    private function validateAdminForLogin(Admin $admin): void
    {
        if ($admin->blocked) {
            throw new Exception(__('auth::app.admin.login.account_blocked'), 400);
        }

        if (! $admin->last_failed_login_at) {
            return;
        }

        if ($admin->login_attempts < self::LOGIN_MAX_ATTEMPTS) {
            return;
        }

        $lastFailedLogin = Carbon::parse($admin->last_failed_login_at);

        if ($lastFailedLogin->diffInRealMinutes(Carbon::now()) < self::LOGIN_LOCKOUT_MINUTES) {
            throw new Exception(__('auth::app.admin.login.temporarily_blocked'), 429);
        }

        // Cool-down expired — clear the temporary lockout counter.
        $admin->login_attempts = 0;
        $admin->last_failed_login_at = null;
        $admin->save();
    }

    private function handleFailedLogin(?Admin $admin): void
    {
        if (! $admin) {
            return;
        }

        // Temporary lockout only — never flip `blocked` here. Permanent blocks
        // are an admin/security action, not a password-guess side effect.
        $admin->increment('login_attempts');
        $admin->last_failed_login_at = now();
        $admin->save();
    }

    /** @throws Exception */
    private function validateAdminIsActive(Admin $admin): void
    {
        if ($admin->blocked) {
            Auth::guard($this->guard)->logout();
            throw new Exception(__('auth::app.admin.login.account_blocked'), 400);
        }

        if (! $admin->is_active) {
            Auth::guard($this->guard)->logout();
            throw new Exception(__('auth::app.admin.login.account_inactive'), 403);
        }
    }
}
