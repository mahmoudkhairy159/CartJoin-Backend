<?php

declare(strict_types=1);

namespace Modules\User\App\Contracts;

use Modules\BaseModule\App\Contracts\BaseServiceInterface;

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

   
}
