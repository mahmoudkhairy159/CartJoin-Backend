<?php

declare(strict_types=1);

namespace Modules\Auth\App\Contracts\Admin;

use Modules\Admin\App\Models\Admin;

interface AuthServiceInterface
{
    /**
     * Attempt admin login.
     *
     * @throws \Exception
     */
    public function login(array $credentials): array;

    /**
     * Return the currently authenticated admin.
     */
    public function getAuthenticatedAdmin(): Admin;

    /**
     * Update the authenticated admin's profile.
     *
     * @throws \Exception
     */
    public function updateProfile(array $data): Admin;

    /**
     * Change the authenticated admin's password (requires old password).
     *
     * @throws \Exception
     */
    public function updatePassword(Admin $admin, array $data): bool;

    /**
     * Log the admin out.
     */
    public function logout(): void;

    /**
     * Issue a new JWT token and return it with its TTL.
     */
    public function refreshToken(): array;

    /**
     * Persist an FCM push token for the authenticated admin.
     */
    public function setFcmToken(array $data): mixed;

    /**
     * Retrieve stored FCM tokens for the authenticated admin.
     */
    public function getFcmToken(): array;

    /**
     * Deactivate (delete) the admin account and revoke the session.
     */
    public function deleteAccount(int $id): bool;
}
