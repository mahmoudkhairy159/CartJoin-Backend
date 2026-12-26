<?php

declare(strict_types=1);

namespace Modules\Auth\App\Contracts\Vendor;

use Modules\VendorAdmin\App\Models\VendorAdmin;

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
    public function getAuthenticatedVendorAdmin(): VendorAdmin;

    public function profile(): VendorAdmin;

    /**
     * Update the authenticated vendor admin's profile.
     *
     * @throws \Exception
     */
    public function updateProfile(array $data): VendorAdmin;

    /**
     * Change the authenticated vendor admin's password (requires old password).
     *
     * @throws \Exception
     */
    public function updatePassword(VendorAdmin $admin, array $data): bool;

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
