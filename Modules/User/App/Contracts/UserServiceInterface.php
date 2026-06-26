<?php

declare(strict_types=1);

namespace Modules\User\App\Contracts;

use Illuminate\Http\UploadedFile;
use Modules\BaseModule\App\Contracts\BaseServiceInterface;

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

    public function toggleIsActive(int $id);

    public function verify($userId);

    // Notifications / FCM
    public function setFcmToken(array $data);

    public function getUserNotificationSettings($user);

    public function updateUserNotificationSettings($user, array $data);

    public function updateUserLastLoginAt($user);

    public function findByEmail(string $email);

    // Misc
    public function getUsersByBucketId($bucketId);

    public function filter(array $filters);

    public function first();

    /**
     * Dispatch user import job.
     *
     * @return array{success: bool, message: string, data?: array<string, mixed>, errors?: array<int|string, mixed>}
     */
    public function import(UploadedFile $file, int $chunkSize = 1000, ?int $tenantId = null, bool $override = true): array;

    /**
     * Validate user import without persisting (dry-run).
     *
     * @return array{success: bool, message: string, data?: array<string, mixed>, errors?: array<int|string, mixed>}
     */
    public function validateImport(UploadedFile $file, int $chunkSize = 1000, ?int $tenantId = null, bool $override = true): array;
}
