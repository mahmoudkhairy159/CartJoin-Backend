<?php

declare(strict_types=1);

namespace Modules\Auth\App\Services\Admin;

use Carbon\Carbon;
use Exception;
use Illuminate\Support\Facades\Auth;
use Modules\Admin\App\Models\Admin;
use Modules\Admin\App\Repositories\AdminRepository;
use Modules\Auth\App\Contracts\Admin\AuthServiceInterface;

class AuthService implements AuthServiceInterface
{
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
            'email'    => $admin ? $admin->email : $credentials['identity'],
            'password' => $credentials['password'],
        ];

        if (! $jwtToken = Auth::guard($this->guard)->attempt($authCredentials)) {
            $this->handleFailedLogin($admin);
            throw new Exception(__('auth::app.admin.login.invalid_identity_or_password'), 401);
        }

        if ($admin) {
            $this->adminRepository->resetLoginAttempts($admin->id);
            $admin->last_login_at = now();
            $admin->save();
        }

        $this->validateAdminIsActive($admin);

        return [
            'admin'              => $admin,
            'token'              => $jwtToken,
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
        $admin              = $this->getAuthenticatedAdmin();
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

    public function refreshToken(): array
    {
        return [
            'access_token'       => auth($this->guard)->refresh(),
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

    /** @throws Exception */
    private function validateAdminForLogin(Admin $admin): void
    {
        if ($admin->blocked) {
            throw new Exception(__('auth::app.admin.login.account_blocked'), 400);
        }

        if ($admin->last_failed_login_at) {
            $lastFailedLogin = Carbon::parse($admin->last_failed_login_at);

            if (
                $admin->login_attempts >= 5 &&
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

            if ($admin->login_attempts >= 5) {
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
