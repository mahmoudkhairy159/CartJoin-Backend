<?php

declare(strict_types=1);

namespace Modules\Auth\App\Contracts\User;

use Modules\User\App\Models\User;

interface AuthServiceInterface
{
    /**
     * Authenticate a user and return token data.
     *
     * @throws \Exception
     */
    public function login(array $credentials): array;

    /**
     * Return the currently authenticated user.
     */
    public function getAuthenticatedUser(): User;

    /**
     * Log the user out.
     */
    public function logout(): void;

    /**
     * Issue a new JWT token and return it with its TTL.
     */
    public function refreshToken(): array;

    /**
     * Authenticate or register a user via an OAuth provider token.
     */
    public function socialLoginOrRegister(string $provider, string $providerToken, array $deviceData = []): array;

    /**
     * Persist an FCM push token for the authenticated user.
     */
    public function setFcmToken(array $data): mixed;

    /**
     * Generate a test JWT (development / QA only).
     */
    public function getTestToken(): array;

    /**
     * Soft-delete the user account and revoke the session.
     */
    public function deleteAccount(int $id): bool;
}
