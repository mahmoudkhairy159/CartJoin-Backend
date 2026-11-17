<?php

declare(strict_types=1);

namespace Modules\PriceList\App\Services;

use App\Contracts\Tenancy\TenantContextInterface;
use Exception;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Modules\BaseModule\App\Repositories\CustomBaseRepository;
use Modules\BaseModule\App\Services\BaseService;
use Modules\PriceList\App\Contracts\UserGroupServiceInterface;
use Modules\PriceList\App\Models\UserGroup;
use Modules\PriceList\App\Repositories\UserGroupRepository;

class UserGroupService extends BaseService implements UserGroupServiceInterface
{
    public function __construct(
        private readonly UserGroupRepository $userGroupRepository,
    ) {}

    protected function getRepository(): CustomBaseRepository
    {
        return $this->userGroupRepository;
    }

    /**
     * Create a user group. Tenant identity is never trusted from the request
     * body for scoped guards — it is stamped from the authenticated user
     * (FlashSale/Brand pattern; constitution Principle I).
     */
    public function createOne(array $data): Model
    {
        if ($this->currentGuardIsAdmin()) {
            return parent::createOne($data);
        }

        unset($data['tenant_id']);

        $tenantId = $this->resolvedTenantId();
        if ($tenantId === null) {
            throw new Exception(__('basemodule::app.unauthenticated'));
        }

        $data['tenant_id'] = $tenantId;

        return parent::createOne($data);
    }

    /**
     * Tenant identity must never change after creation for scoped guards
     * (anti-takeover). Admin is allowed to reassign.
     */
    public function updateOne(array $data, int $id): bool
    {
        if (! $this->currentGuardIsAdmin()) {
            unset($data['tenant_id']);
        }

        return parent::updateOne($data, $id);
    }

    /**
     * Idempotently add users to a group's membership (tenant-scoped pivot).
     *
     * @param  int[]  $userIds
     */
    public function addMembers(int $groupId, array $userIds): void
    {
        $group = $this->findOrFailTenantOwned($groupId);
        $userIds = array_values(array_unique(array_filter(array_map('intval', $userIds))));

        if (empty($userIds)) {
            return;
        }

        $ownedUserIds = DB::table('tenant_customers')
            ->where('tenant_id', $group->tenant_id)
            ->whereIn('user_id', $userIds)
            ->pluck('user_id')
            ->map(fn ($id): int => (int) $id)
            ->all();

        $rows = array_map(fn ($userId) => [
            'user_group_id' => $group->id,
            'user_id' => $userId,
        ], $ownedUserIds);

        DB::table('user_group_members')->insertOrIgnore($rows);
    }

    /**
     * Remove a single user from a group's membership.
     *
     * @return bool true when a membership row was deleted; false when the user
     *              was not a member of the group.
     */
    public function removeMember(int $groupId, int $userId): bool
    {
        $group = $this->findOrFailTenantOwned($groupId);

        return DB::table('user_group_members')
            ->where('user_group_id', $group->id)
            ->where('user_id', $userId)
            ->delete() > 0;
    }

    /**
     * Paginated list of a group's members.
     */
    public function getMembers(int $groupId, array $filters = [], int $perPage = 15): LengthAwarePaginator
    {
        $group = $this->findOrFailTenantOwned($groupId);

        return $group->users()
            ->select('users.id', 'users.name', 'users.email')
            ->paginate($perPage);
    }

    /**
     * Resolve the ids of every group a user belongs to within a tenant.
     *
     * @return int[]
     */
    public function getGroupIdsForUser(int $userId, int $tenantId): array
    {
        return DB::table('user_group_members')
            ->join('user_groups', 'user_groups.id', '=', 'user_group_members.user_group_id')
            ->where('user_groups.tenant_id', $tenantId)
            ->where('user_group_members.user_id', $userId)
            ->pluck('user_group_members.user_group_id')
            ->all();
    }

    /**
     * Resolve the group, enforcing tenant ownership for scoped guards.
     * Admin surface skips ownership (cross-tenant oversight).
     */
    protected function findOrFailTenantOwned(int $groupId): UserGroup
    {
        /** @var UserGroup $group */
        $group = UserGroup::query()->findOrFail($groupId);

        if (! $this->currentGuardIsAdmin()) {
            $tenantId = $this->resolvedTenantId();
            if ($tenantId === null || (int) $group->tenant_id !== $tenantId) {
                // 404, never 403 — anti-enumeration (constitution Principle I).
                abort(404, __('basemodule::app.not-found'));
            }
        }

        return $group;
    }

    protected function currentGuardIsAdmin(): bool
    {
        return Auth::getDefaultDriver() === 'admin-api' || Auth::guard('admin-api')->check();
    }

    protected function resolvedTenantId(): ?int
    {
        return app(TenantContextInterface::class)->id();
    }
}
