<?php

declare(strict_types=1);

namespace Modules\Auth\App\Contracts\User;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Modules\User\App\Models\User;

interface AuthServiceInterface
{
    /**
     * Authenticate a user and return token data.
     *
     * @throws \Exception
     */
    public function login(array $credentials): array;

    public function loginToPlatform(array $credentials): array;

    /**
     * Return the currently authenticated user.
     */
    public function getAuthenticatedUser(): User;

    /**
     * Log the user out.
     */
    public function logout(): void;

    public function logoutEverywhere(int $userId, int $tokenVersion): void;

    public function sessions(User $user, int $page = 1): LengthAwarePaginator;

    public function revokeSession(User $user, int $sessionId): bool;

    /**
     * Issue a new JWT token and return it with its TTL.
     */
    public function refreshToken(): array;

    /**
     * Authenticate or register a user via an OAuth provider token.
     */
    public function socialLoginOrRegister(string $provider, string $providerToken, array $deviceData = []): array;

    /**
     * Complete an OAuth redirect flow: resolve the provider user from the
     * authorization code in the request, find-or-create the local user, link
     * the provider identity, and issue a JWT. REQ-026-005 — routes every model
     * read/write through the repository, never the model directly.
     *
     * @throws \Exception
     */
    public function socialCallbackLogin(string $provider): array;

    /**
     * Persist an FCM push token for the authenticated user.
     */
    public function setFcmToken(array $data): mixed;

    /**
     * Soft-delete the user account and revoke the session.
     */
    public function deleteAccount(int $id, int $tokenVersion, string $password): bool;
}
