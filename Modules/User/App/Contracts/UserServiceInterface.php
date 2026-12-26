<?php

declare(strict_types=1);

namespace Modules\User\App\Contracts;

use Modules\BaseModule\App\Contracts\BaseServiceInterface;
use Modules\User\App\Enums\UserExportJobType;

interface UserServiceInterface extends BaseServiceInterface
{
    public function requireTenantCustomer(?int $tenantId, int $userId): void;

    // Entity-specific list variants
    public function getAllTenantUsers(int $tenantId, array $filters = [], array $with = [], array $selected = [], ?string $sortBy = null, string $sortDirection = 'desc', $perPage = 15, array $withCount = []);

    // Profile / image / language
    public function updateUserImage(int $id, array $data);

    public function updateUserLanguage(int $id, array $data);

    public function updateUserPreferences(int $id, array $data);

    // Account lifecycle
    public function deleteUserAccount(int $id): bool;

    public function restoreUserAccount(int $id);

    public function closedAccount(int $id): array;

    public function inviteUser(int $id, string $ip, string $locale): void;

    public function toggleIsActive(int $id);

    public function verify($userId);

    // Notifications / FCM
    // NOTE: setFcmToken() is owned by the Auth module, not User (029 audit).

    public function updateUserLastLoginAt($user);

    // Export / import-preview job polling (PERF-001)
    public function showExportJob(string $publicId, string $requesterGuard, ?int $requesterId, UserExportJobType $expectedType = UserExportJobType::EXPORT): array;

    public function downloadExportJob(string $publicId, string $requesterGuard, ?int $requesterId): array;
}
