<?php

declare(strict_types=1);

namespace Modules\User\App\Contracts;

use Modules\BaseModule\App\Contracts\BaseServiceInterface;
use Modules\User\App\Models\User;

/**
 * User management contract — CRUD, profile, notifications, account lifecycle.
 *
 * Authentication concerns (login, logout, password reset, OTP) have been
 * extracted to Modules\Auth\App\Contracts\User\AuthServiceInterface and
 * Modules\Auth\App\Contracts\User\PasswordResetServiceInterface.
 */
interface UserServiceInterface extends BaseServiceInterface
{
    // Entity-specific list variants
    public function getAllTenantUsers(int $tenantId, array $filters = [], array $with = [], array $selected = [], ?string $sortBy = null, string $sortDirection = 'desc', $perPage = 15, array $withCount = []);

    public function getAllActiveUsers(array $filters = [], array $with = [], array $selected = [], ?string $sortBy = null, string $sortDirection = 'asc', $perPage = 15, array $withCount = []);

    // Profile / image / language
    public function updateUserImage(int $id, array $data);

    public function updateUserLanguage(int $id, array $data);

    // Account lifecycle
    public function deleteUserAccount(int $id): bool;

    public function restoreUserAccount(int $id);

    public function toggleUserStatus(int $id);

    public function verify($userId);

    // Notifications / FCM
    public function setFcmToken(array $data);

    public function getUserNotificationSettings($user);

    public function updateUserNotificationSettings($user, array $data);

    public function updateUserLastLoginAt($user);

    // Password helpers (called by auth layer)
    public function updatePassword(User $user, $password);

    public function findByEmail(string $email);

    // Misc
    public function getUsersByBucketId($bucketId);

    public function filter(array $filters);

    public function first();

    public function requestPhoneChange(User $user, string $phone): bool;

    public function confirmPhoneChange(User $user, string $otpCode): bool;
}
