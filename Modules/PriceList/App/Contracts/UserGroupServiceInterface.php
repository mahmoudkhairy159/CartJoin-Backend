<?php

declare(strict_types=1);

namespace Modules\PriceList\App\Contracts;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Modules\BaseModule\App\Contracts\BaseServiceInterface;

/**
 * CRUD + membership contract for tenant-scoped user groups (customer segments
 * used to target price lists). Mirrors the CRUD-service half of FlashSale's
 * three-contract split (the read-only resolver is PriceListResolverInterface).
 */
interface UserGroupServiceInterface extends BaseServiceInterface
{
    public function archive(int $groupId): void;

    public function history(int $groupId): LengthAwarePaginator;

    /**
     * Idempotently add users to a group's membership (tenant-scoped pivot).
     *
     * @param  int[]  $userIds
     */
    public function addMembers(int $groupId, array $userIds): void;

    /**
     * Remove a single user from a group's membership.
     *
     * @return bool true when a membership row was deleted; false when the user
     *              was not a member of the group (caller should surface 404).
     */
    public function removeMember(int $groupId, int $userId): bool;

    /**
     * Paginated list of a group's members.
     */
    public function getMembers(int $groupId, array $filters = [], int $perPage = 15): LengthAwarePaginator;

    /**
     * Resolve the ids of every group a user belongs to within a tenant.
     * Used internally by the price-list resolver to scope group-targeted lists.
     *
     * @return int[]
     */
    public function getGroupIdsForUser(int $userId, int $tenantId): array;
}
