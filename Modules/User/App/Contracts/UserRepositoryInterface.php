<?php

declare(strict_types=1);

namespace Modules\User\App\Contracts;

use Illuminate\Database\Eloquent\Builder;
use Modules\BaseModule\App\Contracts\CrudRepositoryInterface;
use Modules\User\App\Models\User;

interface UserRepositoryInterface extends CrudRepositoryInterface
{
    public function registerCentralCustomer(array $attributes): User;

    public function belongsToTenant(int $tenantId, int $userId): bool;

    public function lockCentralCustomer(int $id): ?User;

    public function updateUserImage(User $customer, ?string $path): void;

    public function updateUserLanguage(int $id, array $data): User;

    public function updateUserPreferences(int $id, array $data): User;

    public function updateUserLastLoginAt(User $user): void;

    public function toggleIsActive(int $id): User;

    public function markClosed(User $user): void;

    public function getAllTenantUsers(int $tenantId, array $filters = [], array $with = [], array $selected = [], ?string $sortBy = null, string $sortDirection = 'desc', array $withCount = []): Builder;

    public function setFcmToken(array $data, ?int $sessionId = null): mixed;

    public function findByIdentity(string $identity, ?int $tenantId = null): ?User;

    public function findByProviderIdentity(string $provider, string $providerId, int $tenantId): ?User;

    public function findByEmailAndTenant(string $email, int $tenantId): ?User;

    public function lockClosedCustomer(int $id): User;

    public function closedCustomer(int $id): User;

    public function loadOriginTenant(User $user): void;

    public function saveSecurityChanges(User $user, array $changes): void;

    public function saveProviderIdentity(User $user, string $provider, string $providerId, string $email, ?string $avatar): void;
}
