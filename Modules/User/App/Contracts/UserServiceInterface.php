<?php

declare(strict_types=1);

namespace Modules\User\App\Contracts;

use Illuminate\Http\UploadedFile;
use Modules\BaseModule\App\Contracts\BaseServiceInterface;
use Modules\User\App\Models\User;

interface UserServiceInterface extends BaseServiceInterface
{
    // Entity-specific list variants
    public function getAllTenantUsers(int $tenantId, array $filters = [], array $with = [], array $selected = [], ?string $sortBy = null, string $sortDirection = 'desc', $perPage = 15, array $withCount = []);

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


    public function updateUserLastLoginAt($user);

    // Phone change (currently disabled — early return)
    public function requestPhoneChange(User $user, string $phone): bool;

    public function confirmPhoneChange(User $user, string $otpCode): bool;

    /**
     * Dispatch user import job.
     * Widens BaseServiceInterface::import() with a tenant scoping parameter.
     *
     * @return array{success: bool, message: string, data?: array<string, mixed>, errors?: array<int|string, mixed>}
     */
    public function import(UploadedFile $file, int $chunkSize = 1000, ?int $tenantId = null, bool $override = true): array;

    /**
     * Validate user import without persisting (dry-run).
     * Widens BaseServiceInterface::validateImport() with a tenant scoping parameter.
     *
     * @return array{success: bool, message: string, data?: array<string, mixed>, errors?: array<int|string, mixed>}
     */
    public function validateImport(UploadedFile $file, int $chunkSize = 1000, ?int $tenantId = null, bool $override = true): array;
}
