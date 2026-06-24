<?php

declare(strict_types=1);

namespace Modules\Auth\App\Contracts\Vendor;

/**
 * Vendor-admin authentication contract.
 * Vendor admins follow the same auth pattern as tenant admins.
 * Implement this once the VendorAdmin model and repository are available.
 */
interface AuthServiceInterface
{
    /**
     * Attempt vendor-admin login.
     *
     * @throws \Exception
     */
    public function login(array $credentials): array;

    /**
     * Return the currently authenticated vendor admin.
     */
    public function getAuthenticatedVendorAdmin(): mixed;

    /**
     * Update the authenticated vendor admin's profile.
     *
     * @throws \Exception
     */
    public function updateProfile(array $data): mixed;

    /**
     * Change the authenticated vendor admin's password.
     *
     * @throws \Exception
     */
    public function updatePassword(mixed $admin, array $data): bool;

    /**
     * Log the vendor admin out.
     */
    public function logout(): void;

    /**
     * Issue a new JWT token and return it with its TTL.
     */
    public function refreshToken(): array;

    /**
     * Persist an FCM push token for the authenticated vendor admin.
     */
    public function setFcmToken(array $data): mixed;

    /**
     * Soft-delete the vendor admin account and revoke the session.
     */
    public function deleteAccount(int $id): bool;
}
