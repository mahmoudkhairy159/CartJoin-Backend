<?php

declare(strict_types=1);

namespace Modules\Admin\App\Contracts;

use Modules\Admin\App\Models\Admin;

interface AuthServiceInterface
{
    /**
     * Attempt admin login
     *
     * @throws \Exception
     */
    public function login(array $credentials): array;

    /**
     * Get authenticated admin
     */
    public function getAuthenticatedAdmin(): Admin;

    /**
     * Update authenticated admin profile
     *
     * @throws \Exception
     */
    public function updateProfile(array $data): Admin;

    /**
     * Logout admin
     */
    public function logout(): void;

    /**
     * Refresh admin token
     */
    public function refreshToken(): array;

    /**
     * Set FCM token for admin
     */
    public function setFcmToken(array $data): mixed;

    /**
     * Get FCM token for admin
     */
    public function getFcmToken(): array;
    }
