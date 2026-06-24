<?php

namespace Modules\User\App\Contracts;

use Modules\BaseModule\App\Contracts\BaseServiceInterface;
use Modules\User\App\Http\Requests\User\Auth\ResetPasswordRequest;
use Modules\User\App\Models\User;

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

    // Auth
    public function login(array $credentials): array;

    public function resetPassword(ResetPasswordRequest $request);

    public function verifyOtp(array $data);

    public function socialLoginOrRegister(string $provider, string $providerToken, array $deviceData = []);

    public function updatePassword(User $user, $password);

    public function findByEmail(string $email);

    // Misc
    public function getUsersByBucketId($bucketId);

    public function filter(array $filters);

    public function first();

    public function requestPhoneChange(User $user, string $phone): bool;

    public function confirmPhoneChange(User $user, string $otpCode): bool;
}
