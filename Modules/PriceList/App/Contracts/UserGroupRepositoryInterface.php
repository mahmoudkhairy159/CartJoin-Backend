<?php

declare(strict_types=1);

namespace Modules\PriceList\App\Contracts;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Modules\BaseModule\App\Contracts\CrudRepositoryInterface;
use Modules\PriceList\App\Models\UserGroup;

interface UserGroupRepositoryInterface extends CrudRepositoryInterface
{
    public function lockAudience(int $tenantId, int $groupId, bool $requireActive): bool;

    public function hasActiveAudience(int $tenantId, int $groupId): bool;

    public function findForGuard(?int $tenantId, int $groupId, bool $lock): UserGroup;

    public function persist(UserGroup $group): void;

    public function referencedByLists(UserGroup $group): bool;

    public function remove(UserGroup $group): bool;

    public function history(Builder $audit, UserGroup $group): LengthAwarePaginator;

    public function relationships(UserGroup $group, array $userIds): Collection;

    public function manualMembers(int $groupId, array $userIds): array;

    public function addMembers(int $groupId, array $members, Collection $relationships): void;

    public function removeMember(int $groupId, int $userId): int;

    public function members(UserGroup $group, bool $includeContactDetails, int $perPage): LengthAwarePaginator;

    public function getGroupIdsForUser(int $userId, int $tenantId): array;
}
