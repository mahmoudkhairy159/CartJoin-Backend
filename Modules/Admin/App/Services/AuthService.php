<?php

declare(strict_types=1);

namespace Modules\Admin\App\Services;

use Carbon\Carbon;
use Exception;
use Illuminate\Support\Facades\Auth;
use Modules\Admin\App\Contracts\AuthServiceInterface;
use Modules\Admin\App\Models\Admin;
use Modules\Admin\App\Repositories\AdminRepository;

class AuthService implements AuthServiceInterface
{
    public function __construct(
        private readonly AdminRepository $adminRepository,
        private readonly string $guard = 'admin-api'
    ) {}

    /**
     * Attempt admin login
     *
     * @throws Exception
     */
    public function login(array $credentials): array
    {
        $admin = $this->adminRepository->findByIdentity($credentials['identity']);

        // Check if admin exists
        if ($admin) {
            $this->validateAdminForLogin($admin);
        }

        // Prepare credentials for authentication
        $authCredentials = [
            'email' => $admin ? $admin->email : $credentials['identity'],
            'password' => $credentials['password'],
        ];

        // Attempt login
        if (! $jwtToken = Auth::guard($this->guard)->attempt($authCredentials)) {
            $this->handleFailedLogin($admin);
            throw new Exception(__('admin::app.auth.login.invalid_identity_or_password'), 401);
        }

        // Reset login attempts on successful login
        if ($admin) {
            $this->adminRepository->resetLoginAttempts($admin->id);
            $admin->last_login_at = now();
            $admin->save();
        }

        // Check if admin is inactive or blocked after successful authentication
        $this->validateAdminIsActive($admin);

        return [
            'admin' => $admin,
            'token' => $jwtToken,
            'expires_in_minutes' => Auth::factory()->getTTL(),
        ];
    }

    /**
     * Get authenticated admin
     */
    public function getAuthenticatedAdmin(): Admin
    {
        return Auth::guard($this->guard)->user();
    }

    /**
     * Update authenticated admin profile
     *
     * @throws Exception
     */
    public function updateProfile(array $data): Admin
    {
        $admin = $this->getAuthenticatedAdmin();
        $data['updated_by'] = $admin->id;

        // Handle password update
        if (! isset($data['password']) || ! $data['password']) {
            unset($data['password']);
        }

        // Reset login attempts if unblocked
        if (isset($data['blocked']) && $data['blocked'] == 0) {
            $data['login_attempts'] = 0;
        }

        $this->adminRepository->updateOne($data, $admin->id);

        return $this->adminRepository->find($admin->id);
    }

    /**
     * Logout admin
     */
    public function logout(): void
    {
        Auth::guard($this->guard)->logout();
    }

    /**
     * Refresh admin token
     */
    public function refreshToken(): array
    {
        return [
            'access_token' => auth($this->guard)->refresh(),
            'expires_in_minutes' => auth()->factory()->getTTL(),
        ];
    }

    /**
     * Validate admin for login attempt
     *
     * @throws Exception
     */
    private function validateAdminForLogin(Admin $admin): void
    {
        // Check if admin is blocked
        if ($admin->blocked) {
            throw new Exception(__('admin::app.auth.login.account_blocked'), 400);
        }

        // Check login attempts and temporary block
        if ($admin->last_failed_login_at) {
            $lastFailedLogin = Carbon::parse($admin->last_failed_login_at);

            if (
                $admin->login_attempts >= 5 &&
                ! $admin->blocked &&
                $lastFailedLogin->diffInRealMinutes(Carbon::now()) < 1
            ) {
                throw new Exception(
                    __('admin::app.auth.login.temporarily_blocked'),
                    429
                );
            }
        }
    }

    /**
     * Handle failed login attempt
     */
    private function handleFailedLogin(?Admin $admin): void
    {
        if ($admin) {
            $admin->increment('login_attempts');
            $admin->last_failed_login_at = now();

            // Block the admin if they exceed 5 attempts
            if ($admin->login_attempts >= 5) {
                $admin->blocked = 1;
            }

            $admin->save();
        }
    }

    /**
     * Validate admin is_active after authentication
     *
     * @throws Exception
     */
    private function validateAdminIsActive(Admin $admin): void
    {
        if (! $admin->is_active || $admin->blocked) {
            $message = $admin->blocked
                ? __('admin::app.auth.login.account_blocked')
                : __('admin::app.auth.login.account_inactive');
            Auth::guard($this->guard)->logout();
            throw new Exception($message, 400);
        }
    }

    /**
     * Set FCM token for admin
     */
    public function setFcmToken(array $data): mixed
    {
        return $this->adminRepository->setFcmToken($data);
    }

    /**
     * Get FCM token for admin
     */
    public function getFcmToken(): array
    {
        return $this->adminRepository->getFcmToken();
    }
}
