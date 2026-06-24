<?php

declare(strict_types=1);

namespace Modules\Auth\App\Services\Vendor;

use Exception;
use Modules\Auth\App\Contracts\Vendor\AuthServiceInterface;

/**
 * Stub implementation for Vendor-admin authentication.
 *
 * Vendor admins mirror the Tenant-admin auth pattern.
 * Fully implement once Modules\Vendor is scaffolded with
 * VendorAdmin model, VendorAdminRepository, and related notifications.
 */
class AuthService implements AuthServiceInterface
{
    private string $guard = 'vendor-api';

    /** @throws Exception */
    public function login(array $credentials): array
    {
        throw new Exception(__('auth::app.vendor.not-implemented'), 501);
    }

    public function getAuthenticatedVendorAdmin(): mixed
    {
        return auth($this->guard)->user();
    }

    /** @throws Exception */
    public function updateProfile(array $data): mixed
    {
        throw new Exception(__('auth::app.vendor.not-implemented'), 501);
    }

    /** @throws Exception */
    public function updatePassword(mixed $admin, array $data): bool
    {
        throw new Exception(__('auth::app.vendor.not-implemented'), 501);
    }

    public function logout(): void
    {
        auth()->guard($this->guard)->logout();
    }

    public function refreshToken(): array
    {
        return [
            'token'              => auth($this->guard)->refresh(),
            'expires_in_minutes' => auth()->factory()->getTTL(),
        ];
    }

    /** @throws Exception */
    public function setFcmToken(array $data): mixed
    {
        throw new Exception(__('auth::app.vendor.not-implemented'), 501);
    }

    /** @throws Exception */
    public function deleteAccount(int $id): bool
    {
        throw new Exception(__('auth::app.vendor.not-implemented'), 501);
    }
}
