<?php

declare(strict_types=1);

namespace Modules\PriceList\App\Repositories;

use App\Support\ApiPagination;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Modules\BaseModule\App\Repositories\CustomBaseRepository;
use Modules\PriceList\App\Contracts\UserGroupRepositoryInterface;
use Modules\PriceList\App\Models\UserGroup;

class UserGroupRepository extends CustomBaseRepository implements UserGroupRepositoryInterface
{
    public function model(): string
    {
        return UserGroup::class;
    }

    protected function fileFields(): array
    {
        return [];
    }

    public function lockAudience(int $tenantId, int $groupId, bool $requireActive): bool
    {
        return DB::table('user_groups')->where('tenant_id', $tenantId)
            ->where('id', $groupId)
            ->when($requireActive, fn ($group) => $group->whereNull('archived_at'))
            ->lockForUpdate()->first(['id']) !== null;
    }

    public function hasActiveAudience(int $tenantId, int $groupId): bool
    {
        return DB::table('user_groups')->where('tenant_id', $tenantId)->where('id', $groupId)
            ->whereNull('archived_at')->exists();
    }

    public function findForGuard(?int $tenantId, int $groupId, bool $lock): UserGroup
    {
        return UserGroup::query()
            ->when($tenantId !== null, fn ($query) => $query->where('tenant_id', $tenantId))
            ->when($lock, fn ($query) => $query->lockForUpdate())
            ->findOrFail($groupId);
    }

    public function persist(UserGroup $group): void
    {
        if (! $group->save()) {
            throw new \RuntimeException(__('basemodule::app.update-failed'));
        }
    }

    public function referencedByLists(UserGroup $group): bool
    {
        // Even a mismatched legacy foreign key would cascade on delete.
        return DB::table('price_lists')->where('user_group_id', $group->id)->sharedLock()->first(['id']) !== null
            || DB::table('price_list_versions')->where('user_group_id', $group->id)->sharedLock()->first(['id']) !== null;
    }

    public function remove(UserGroup $group): bool
    {
        if (! $group->delete()) {
            throw new \RuntimeException(__('basemodule::app.delete-failed'));
        }

        return true;
    }

    public function history(Builder $audit, UserGroup $group): LengthAwarePaginator
    {
        return $audit
            ->without(['subject', 'causer'])
            ->where('subject_type', $group->getMorphClass())
            ->where('subject_id', $group->id)
            ->whereIn('event', ['user_group.created', 'user_group.updated', 'user_group.archived',
                'user_group.members_added', 'user_group.member_removed', 'user_group.segment_published'])
            ->orderByDesc('id')->paginate(20);
    }

    public function relationships(UserGroup $group, array $userIds): Collection
    {
        return DB::table('tenant_customers')->join('users', 'users.id', '=', 'tenant_customers.user_id')
            ->where('tenant_customers.tenant_id', $group->tenant_id)
            ->where('users.is_guest', 0)->whereNull('users.deleted_by_user_at')
            ->whereIn('tenant_customers.user_id', $userIds)->pluck('tenant_customers.id', 'tenant_customers.user_id');
    }

    public function manualMembers(int $groupId, array $userIds): array
    {
        return DB::table('user_group_members')->where('user_group_id', $groupId)
            ->whereNotNull('tenant_customer_id')->whereNull('segment_version_id')
            ->whereIn('user_id', $userIds)->pluck('user_id')->map(fn ($id) => (int) $id)->all();
    }

    public function addMembers(int $groupId, array $members, Collection $relationships): void
    {
        DB::table('user_group_member_exclusions')->where('user_group_id', $groupId)
            ->whereIn('tenant_customer_id', $relationships->values()->all())->delete();
        DB::table('user_group_members')->upsert($members, ['user_group_id', 'user_id'], ['tenant_customer_id', 'segment_version_id', 'evaluated_at']);
    }

    public function removeMember(int $groupId, int $userId): int
    {
        $membership = DB::table('user_group_members')->where('user_group_id', $groupId)->where('user_id', $userId);
        $relationshipId = (clone $membership)->value('tenant_customer_id');
        if ($relationshipId !== null) {
            DB::table('user_group_member_exclusions')->insertOrIgnore([
                'user_group_id' => $groupId, 'tenant_customer_id' => $relationshipId,
            ]);
        }

        return $membership->delete();
    }

    public function members(UserGroup $group, bool $includeContactDetails, int $perPage): LengthAwarePaginator
    {
        return $group->users()
            ->where('users.is_guest', 0)
            ->whereNull('users.deleted_by_user_at')
            ->join('tenant_customers', fn ($join) => $join
                ->on('tenant_customers.id', '=', 'user_group_members.tenant_customer_id')
                ->on('tenant_customers.user_id', '=', 'users.id')->where('tenant_customers.tenant_id', $group->tenant_id))
            ->select('users.id', 'users.name', 'users.is_active', 'users.blocked',
                'tenant_customers.is_active as store_active', 'tenant_customers.blocked as store_blocked',
                'user_group_members.segment_version_id', 'user_group_members.evaluated_at',
                ...($includeContactDetails ? ['users.email'] : []))
            ->orderBy('users.id')
            ->paginate(ApiPagination::limit($perPage));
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
            ->join('tenant_customers', fn ($join) => $join
                ->on('tenant_customers.id', '=', 'user_group_members.tenant_customer_id')
                ->on('tenant_customers.tenant_id', '=', 'user_groups.tenant_id')
                ->on('tenant_customers.user_id', '=', 'user_group_members.user_id'))
            ->where('user_groups.tenant_id', $tenantId)
            ->whereNull('user_groups.archived_at')
            ->where('tenant_customers.is_active', 1)
            ->where('tenant_customers.blocked', 0)
            ->where('user_group_members.user_id', $userId)
            ->pluck('user_group_members.user_group_id')
            ->all();
    }
}
