<?php

namespace Modules\User\App\Contracts;

use Modules\User\App\Http\Requests\Api\Auth\ResetPasswordRequest;
use Modules\User\App\Models\User;

interface UserServiceInterface
{
    /**
     * Get all users with filtering and pagination
     *
     * @return \Illuminate\Contracts\Pagination\LengthAwarePaginator
     */
    public function getAllUsers(array $filters = [], array $with = [], array $selected = [], ?string $sortBy = null, string $sortDirection = 'desc', $perPage = 15, array $withCount = []);

    /**
     * Get all tenant users with filtering and pagination
     *
     * @return \Illuminate\Contracts\Pagination\LengthAwarePaginator
     */
    public function getAllTenantUsers(int $tenantId, array $filters = [], array $with = [], array $selected = [], ?string $sortBy = null, string $sortDirection = 'desc', $perPage = 15, array $withCount = []);

    /**
     * Get all active drivers with filtering and pagination
     *
     * @return \Illuminate\Contracts\Pagination\LengthAwarePaginator
     */
    public function getAllActiveUsers(array $filters = [], array $with = [], array $selected = [], ?string $sortBy = null, string $sortDirection = 'asc', $perPage = 15, array $withCount = []);

    /**
     * Get user route shifts with filtering and pagination
     *
     * @return \Illuminate\Contracts\Pagination\LengthAwarePaginator
     */
    public function getUserRoutShifts(int $userId, array $filters = [], array $with = [], array $selected = [], ?string $sortBy = null, string $sortDirection = 'desc', $perPage = 15, array $withCount = []);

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
    public function deleteOne(int $id);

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
     * @return \Illuminate\Database\Eloquent\Collection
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
     * @return \Illuminate\Database\Eloquent\Builder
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
     * Attempt admin login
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
     * @return \Symfony\Component\HttpFoundation\BinaryFileResponse|array
     */
    public function exportUsers(array $filters = [], int $chunkSize = 1000);

    /**
     * Dispatch import users job
     */
    public function importUsers(\Illuminate\Http\UploadedFile $file, int $chunkSize = 1000, ?int $tenantId = null, bool $override = true): array;

    /**
     * @return array{success: bool, message: string, data?: array<string, mixed>, errors?: array<int|string, mixed>}
     */
    public function validateImportUsers(\Illuminate\Http\UploadedFile $file, int $chunkSize = 1000, ?int $tenantId = null, bool $override = true): array;

    /**
     * Assign an existing user as parent to a child user
     */
    public function assignParent(int $childId, int $parentId): array;

    /**
     * Create a new parent user and assign to child
     */
    public function createAndAssignParent(array $parentData, int $childId): array;

    /**
     * Assign an existing user as child to a parent user
     */
    public function assignChild(int $parentId, int $childId): array;

    /**
     * Create a new child user and assign to parent
     */
    public function createAndAssignChild(array $childData, int $parentId): array;

    /**
     * Remove parent-child relationship
     */
    public function removeParent(int $childId, int $parentId): array;

    /**
     * Remove child-parent relationship
     */
    public function removeChild(int $parentId, int $childId): array;

    /**
     * Get user's parents
     *
     * @return \Illuminate\Contracts\Pagination\LengthAwarePaginator
     */
    public function getUserParents(int $id, array $filters = [], array $with = [], array $selected = [], ?string $sortBy = null, string $sortDirection = 'desc', $perPage = 15, array $withCount = []);

    /**
     * Get user's children
     *
     * @return \Illuminate\Contracts\Pagination\LengthAwarePaginator
     */
    public function getUserChildren(int $id, array $filters = [], array $with = [], array $selected = [], ?string $sortBy = null, string $sortDirection = 'desc', $perPage = 15, array $withCount = []);

    /**
     * Restore user account
     */
    public function restoreUserAccount(int $id);

    public function requestPhoneChange(User $user, string $phone): bool;

    public function confirmPhoneChange(User $user, string $otpCode): bool;
}
