<?php

namespace Modules\User\App\Contracts;

use App\Contracts\BaseServiceInterface;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\UploadedFile;
use Modules\User\App\Http\Requests\User\Auth\ResetPasswordRequest;
use Modules\User\App\Models\User;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

interface UserServiceInterface extends BaseServiceInterface
{
    /**
     * Get all users with filtering and pagination
     *
     * @return LengthAwarePaginator
     */
    public function getAllUsers(array $filters = [], array $with = [], array $selected = [], ?string $sortBy = null, string $sortDirection = 'desc', $perPage = 15, array $withCount = []);

    /**
     * Get all tenant users with filtering and pagination
     *
     * @return LengthAwarePaginator
     */
    public function getAllTenantUsers(int $tenantId, array $filters = [], array $with = [], array $selected = [], ?string $sortBy = null, string $sortDirection = 'desc', $perPage = 15, array $withCount = []);

    /**
     * Get all active users with filtering and pagination.
     *
     * @return LengthAwarePaginator
     */
    public function getAllActiveUsers(array $filters = [], array $with = [], array $selected = [], ?string $sortBy = null, string $sortDirection = 'asc', $perPage = 15, array $withCount = []);

    /**
     * Find user by ID
     *
     * @return User|null
     */
    public function findUser(int $id, array $with = [], array $selected = [], array $withCount = []);

    /**
     * Update user image
     *
     * @return User
     */
    public function updateUserImage(int $id, array $data);

    /**
     * Update user language preference
     *
     * @return User
     */
    public function updateUserLanguage(int $id, array $data);

    /**
     * Delete user
     *
     * @return bool
     */
    public function deleteOne(int $id): bool;

    /**
     * Delete user account (self-delete: sets deleted_by_user_at).
     */
    public function deleteUserAccount(int $id): bool;

    /**
     * Set FCM token for user
     *
     * @return mixed
     */
    public function setFcmToken(array $data);

    /**
     * Get user notification settings
     *
     * @param  User  $user
     * @return mixed
     */
    public function getUserNotificationSettings($user);

    /**
     * Update user notification settings
     *
     * @param  User  $user
     * @return mixed
     */
    public function updateUserNotificationSettings($user, array $data);

    /**
     * Update user last login timestamp
     *
     * @param  User  $user
     * @return void
     */
    public function updateUserLastLoginAt($user);

    /**
     * Toggle user status
     *
     * @return User
     */
    public function toggleUserStatus(int $id);

    /**
     * Get users by bucket ID
     *
     * @param  int  $bucketId
     * @return Collection
     */
    public function getUsersByBucketId($bucketId);

    /**
     * Verify user account
     *
     * @param  int  $userId
     * @return bool
     */
    public function verify($userId);

    /**
     * Update user password
     *
     * @param  string  $password
     * @return bool
     */
    public function updatePassword(User $user, $password);

    /**
     * Get first user
     *
     * @return User|null
     */
    public function first();

    /**
     * Update user
     *
     * @return User
     */
    public function update(array $data, int $id);

    /**
     * Find user by email
     *
     * @return User|null
     */
    public function findByEmail(string $email);

    /**
     * Filter users
     *
     * @return Builder
     */
    public function filter(array $filters);

    /**
     * Create user
     *
     * @return User
     */
    public function create(array $data);

    /**
     * Find user by ID
     *
     * @return User|null
     */
    public function find(int $id);

    /**
     * Delete user
     *
     * @return bool
     */
    public function delete(int $id);

    /**
     * Attempt user login.
     *
     * @throws \Exception
     */
    public function login(array $credentials): array;

    /**
     * Reset user password using OTP code
     *
     * @return array
     */
    public function resetPassword(ResetPasswordRequest $request);

    /**
     * Verify OTP code for user
     *
     * @param  array  $data  (expects 'email' and 'code')
     * @return array
     */
    public function verifyOtp(array $data);

    /**
     * Social login or register with provider
     *
     * @return array
     */
    public function socialLoginOrRegister(string $provider, string $providerToken, array $deviceData = []);

    /**
     * Export users directly and return file download
     *
     * @return BinaryFileResponse|array
     */
    public function exportUsers(array $filters = [], int $chunkSize = 1000);

    /**
     * Dispatch import users job
     */
    public function importUsers(UploadedFile $file, int $chunkSize = 1000, ?int $tenantId = null, bool $override = true): array;

    /**
     * @return array{success: bool, message: string, data?: array<string, mixed>, errors?: array<int|string, mixed>}
     */
    public function validateImportUsers(UploadedFile $file, int $chunkSize = 1000, ?int $tenantId = null, bool $override = true): array;

    /**
     * Restore user account
     */
    public function restoreUserAccount(int $id);

    public function requestPhoneChange(User $user, string $phone): bool;

    public function confirmPhoneChange(User $user, string $otpCode): bool;
}
