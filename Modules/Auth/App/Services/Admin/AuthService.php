<?php

declare(strict_types=1);

namespace Modules\Auth\App\Services\Admin;

use Carbon\Carbon;
use Exception;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Modules\Admin\App\Models\Admin;
use Modules\Admin\App\Repositories\AdminRepository;
use Modules\Auth\App\Contracts\Admin\AuthServiceInterface;

class AuthService implements AuthServiceInterface
{
    /**
     * REQ-026-003 — shared brute-force lockout threshold, normalized across
     * every guard to the stricter 3-attempt value (Admin/Vendor previously
     * locked at 5; Tenant already used 3; User had no lockout at all). Kept as
     * a named constant so the threshold is the single source of truth.
     */
    public const LOGIN_MAX_ATTEMPTS = 3;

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
            'email' => $admin ? $admin->email : $credentials['identity'],
            'password' => $credentials['password'],
        ];

        if (! $jwtToken = Auth::guard($this->guard)->attempt($authCredentials)) {
            $this->handleFailedLogin($admin);
            throw new Exception(__('auth::app.admin.login.invalid_identity_or_password'), 401);
        }

        if ($admin) {
            $admin->last_login_at = now();
            $admin->save();
        }

        $this->validateAdminIsActive($admin);

        return [
            'admin' => $admin,
            'token' => $jwtToken,
            'expires_in_minutes' => Auth::factory()->getTTL(),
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

        return (bool) $this->adminRepository->updatePassword($admin->id, $data['password']);
    }

    public function refreshToken(): array
    {
        return [
            'token' => auth($this->guard)->refresh(),
            'expires_in_minutes' => auth()->factory()->getTTL(),
        ];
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

        if ($admin->last_failed_login_at) {
            $lastFailedLogin = Carbon::parse($admin->last_failed_login_at);

            if (
                $admin->login_attempts >= self::LOGIN_MAX_ATTEMPTS &&
                ! $admin->blocked &&
                $lastFailedLogin->diffInRealMinutes(Carbon::now()) < 1
            ) {
                throw new Exception(__('auth::app.admin.login.temporarily_blocked'), 429);
            }
        }
    }

    private function handleFailedLogin(?Admin $admin): void
    {
        if ($admin) {
            $admin->increment('login_attempts');
            $admin->last_failed_login_at = now();

            if ($admin->login_attempts >= self::LOGIN_MAX_ATTEMPTS) {
                $admin->blocked = 1;
            }

            $admin->save();
        }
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
