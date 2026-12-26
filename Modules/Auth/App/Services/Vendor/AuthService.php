<?php

declare(strict_types=1);

namespace Modules\Auth\App\Services\Vendor;

use Carbon\Carbon;
use Exception;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Modules\Auth\App\Contracts\LoginStateRepositoryInterface;
use Modules\Auth\App\Contracts\StaffProfileRepositoryInterface;
use Modules\Auth\App\Contracts\Vendor\AuthServiceInterface;
use Modules\Auth\App\Traits\IssuesJwtSessions;
use Modules\Notification\App\Contracts\NotificationPushEndpointRepositoryInterface;
use Modules\Vendor\App\Contracts\VendorWorkspaceReadInterface;
use Modules\VendorAdmin\App\Contracts\VendorAdminRepositoryInterface;
use Modules\VendorAdmin\App\Contracts\VendorAdminServiceInterface;
use Modules\VendorAdmin\App\Models\VendorAdmin;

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
        private readonly NotificationPushEndpointRepositoryInterface $endpoints,
        private readonly LoginStateRepositoryInterface $loginState,
        private readonly VendorAdminRepositoryInterface $vendorAdminRepository,
        private readonly StaffProfileRepositoryInterface $profiles,
        private readonly string $guard = 'vendor-api'
    ) {}

    /**
     * @throws Exception
     */
    public function login(array $credentials): array
    {
        $vendorAdmin = $this->vendorAdminRepository->findByIdentity($credentials['identity']);

        if ($vendorAdmin) {
            $this->validateVendorAdminForLogin($vendorAdmin);
        }

        $authCredentials = [
            'id' => $vendorAdmin?->id ?? 0,
            'password' => $credentials['password'],
        ];

        if (! $jwtToken = Auth::guard($this->guard)->claims(['notification_session' => (string) Str::uuid()])->attempt($authCredentials)) {
            $this->handleFailedLogin($vendorAdmin);

            throw new Exception(__('auth::app.vendor.login.invalid-credentials'), 401);
        }

        if ($vendorAdmin->blocked) {
            Auth::guard($this->guard)->logout();
            throw new Exception(__('auth::app.vendor.login.account-blocked'), 400);
        }

        if (! $vendorAdmin->is_active || ! app(VendorWorkspaceReadInterface::class)->vendorActive((int) $vendorAdmin->vendor_id)) {
            Auth::guard($this->guard)->logout();
            throw new Exception(__('auth::app.vendor.login.account-inactive'), 403);
        }

        // Persist success-side counters only after every post-auth gate
        // passes — otherwise a 400/403 rejection would wipe failed-attempt
        // history and stamp last_login_at for a session that was never
        // granted.
        try {
            $this->loginState->recordSuccess($vendorAdmin);
        } catch (\Throwable $error) {
            Auth::guard($this->guard)->logout();

            throw $error;
        }

        return [
            'vendor_admin' => $this->profiles->vendorProfile($vendorAdmin, includeVendor: false),
            'token' => $jwtToken,
            'expires_in_minutes' => $this->accessTokenMinutes(),
            'refresh_expires_in_minutes' => $this->refreshWindowMinutes(),
        ];
    }

    public function getAuthenticatedVendorAdmin(): VendorAdmin
    {
        return Auth::guard($this->guard)->user();
    }

    public function profile(): VendorAdmin
    {
        return $this->profiles->vendorProfile($this->getAuthenticatedVendorAdmin());
    }

    /**
     * @throws Exception
     */
    public function updateProfile(array $data): VendorAdmin
    {
        $vendorAdmin = $this->getAuthenticatedVendorAdmin();

        if (! isset($data['password']) || ! $data['password']) {
            unset($data['password']);
        }

        $updated = $this->vendorAdminRepository->updateProfile($vendorAdmin, $data);

        return $this->profiles->vendorProfile($updated);
    }

    /**
     * @throws Exception
     */
    public function updatePassword(VendorAdmin $admin, array $data): bool
    {
        if (isset($data['old_password']) && ! Hash::check($data['old_password'], $admin->password)) {
            throw new Exception(__('auth::app.vendor.password.old-password-incorrect'), 401);
        }

        return $this->vendorAdminRepository->updatePassword($admin, $data['password']);
    }

    public function logout(): void
    {
        $this->endpoints->revoke($this->getAuthenticatedVendorAdmin(), staffSession: $this->endpoints->staffSession($this->guard));
        Auth::guard($this->guard)->logout();
    }

    /**
     * SEC-011 — accepts a token past `exp` but inside the refresh window, and
     * re-checks the `tkv` revocation stamp that `auth:vendor-api` would have
     * enforced had this route still been behind it.
     */
    public function refreshToken(): array
    {
        return $this->refreshSession($this->guard);
    }

    public function setFcmToken(array $data): mixed
    {
        return $this->vendorAdminRepository->setFcmToken($data);
    }

    public function deleteAccount(int $id): bool
    {
        $actor = $this->getAuthenticatedVendorAdmin();
        if ((int) $actor->id !== $id) {
            return false;
        }

        $deleted = app(VendorAdminServiceInterface::class)->deleteOwnAccount($actor);

        if ($deleted) {
            Auth::guard($this->guard)->logout();
        }

        return $deleted;
    }

    /**
     * @throws Exception
     */
    private function validateVendorAdminForLogin(VendorAdmin $vendorAdmin): void
    {
        if ($vendorAdmin->blocked) {
            throw new Exception(__('auth::app.vendor.login.account-blocked'), 400);
        }

        if ($vendorAdmin->deleted_by_user_at) {
            throw new Exception(__('auth::app.vendor.account.delete-message'), 400);
        }

        if (! $vendorAdmin->last_failed_login_at) {
            return;
        }

        if ($vendorAdmin->login_attempts < self::LOGIN_MAX_ATTEMPTS) {
            return;
        }

        $lastFailedLogin = Carbon::parse($vendorAdmin->last_failed_login_at);

        if ($lastFailedLogin->diffInRealMinutes(Carbon::now()) < self::LOGIN_LOCKOUT_MINUTES) {
            throw new Exception(__('auth::app.vendor.login.account-temporarily-blocked'), 429);
        }

        $this->loginState->clearFailures($vendorAdmin);
    }

    private function handleFailedLogin(?VendorAdmin $vendorAdmin): void
    {
        if (! $vendorAdmin) {
            return;
        }

        // Temporary lockout only — never flip `blocked` here. Permanent blocks
        // are an admin/security action, not a password-guess side effect.
        $this->loginState->recordFailure($vendorAdmin);
    }
}
