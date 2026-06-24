<?php

declare(strict_types=1);

namespace Modules\Auth\App\Contracts\Tenant;

use Modules\Tenant\App\Models\TenantAdmin;

interface AuthServiceInterface
{
    /**
     * Attempt tenant-admin login.
     *
     * @throws \Exception
     */
    public function login(array $credentials): array;

    /**
     * Return the currently authenticated tenant admin.
     */
    public function getAuthenticatedTenantAdmin(): TenantAdmin;

    /**
     * Update the authenticated tenant admin's profile.
     *
     * @throws \Exception
     */
    public function updateProfile(array $data): TenantAdmin;

    /**
     * Change the authenticated tenant admin's password (requires old password).
     *
     * @throws \Exception
     */
    public function updatePassword(TenantAdmin $admin, array $data): bool;

    /**
     * Log the tenant admin out.
     */
    public function logout(): void;

    /**
     * Issue a new JWT token and return it with its TTL.
     */
    public function refreshToken(): array;

    /**
     * Persist an FCM push token for the authenticated tenant admin.
     */
    public function setFcmToken(array $data): mixed;

    /**
     * Soft-delete the tenant admin account and revoke the session.
     */
    public function deleteAccount(int $id): bool;

    /**
     * Generate a test JWT (development / QA only).
     */
    public function getTestToken(): array;
}
