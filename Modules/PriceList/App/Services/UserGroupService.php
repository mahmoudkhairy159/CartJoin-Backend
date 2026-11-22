<?php

declare(strict_types=1);

namespace Modules\PriceList\App\Services;

use App\Contracts\Tenancy\TenantContextInterface;
use App\Support\ApiPagination;
use Exception;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\AuditLog\App\Contracts\AuditLogServiceInterface;
use Modules\BaseModule\App\Repositories\CustomBaseRepository;
use Modules\BaseModule\App\Services\BaseService;
use Modules\PriceList\App\Contracts\UserGroupServiceInterface;
use Modules\PriceList\App\Models\UserGroup;
use Modules\PriceList\App\Repositories\UserGroupRepository;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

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

        return DB::transaction(function () use ($data): Model {
            $group = parent::createOne($data);
            $this->audit($group, 'user_group.created');

            return $group;
        }, 3);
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

        return DB::transaction(function () use ($data, $id): bool {
            $group = $this->findOrFailTenantOwned($id, lock: true);
            $this->assertMutable($group);
            $group->fill($data);
            if ($group->isDirty()) {
                $group->saveOrFail();
                $this->audit($group, 'user_group.updated');
            }

            return true;
        }, 3);
    }

    public function archive(int $groupId): void
    {
        DB::transaction(function () use ($groupId): void {
            $group = $this->findOrFailTenantOwned($groupId, lock: true);
            if ($group->archived_at === null) {
                $group->forceFill(['archived_at' => now()])->saveOrFail();
                $this->audit($group, 'user_group.archived');
            }
        }, 3);
    }

    public function history(int $groupId): LengthAwarePaginator
    {
        $group = $this->findOrFailTenantOwned($groupId);

        return app(AuditLogServiceInterface::class)->listForTenant((int) $group->tenant_id)
            ->without(['subject', 'causer'])
            ->where('subject_type', $group->getMorphClass())
            ->where('subject_id', $group->id)
            ->whereIn('event', ['user_group.created', 'user_group.updated', 'user_group.archived',
                'user_group.members_added', 'user_group.member_removed', 'user_group.segment_published'])
            ->orderByDesc('id')->paginate(20)
            ->through(fn ($entry): array => [
                'id' => $entry->id,
                'event' => $entry->event,
                'actor_id' => $entry->causer_id,
                'customer_ids' => $entry->properties['user_ids']
                    ?? (isset($entry->properties['user_id']) ? [$entry->properties['user_id']] : []),
                'created_at' => $entry->created_at?->toIso8601String(),
            ]);
    }

    public function deleteOne(int $id): bool
    {
        return DB::transaction(function () use ($id): bool {
            $group = $this->findOrFailTenantOwned($id, lock: true);

            // A locking read sees references created while this transaction
            // was waiting for the group under MySQL's repeatable-read isolation.
            if (DB::table('price_lists')->where('user_group_id', $group->id)->sharedLock()->first(['id'])
                || DB::table('price_list_versions')->where('user_group_id', $group->id)->sharedLock()->first(['id'])) {
                throw new ConflictHttpException(__('pricelist::app.user-groups.price-lists-reference-group'));
            }

            $this->audit($group, 'user_group.deleted');

            return (bool) $group->delete();
        }, 3);
    }

    /**
     * Idempotently add users to a group's membership (tenant-scoped pivot).
     *
     * @param  int[]  $userIds
     */
    public function addMembers(int $groupId, array $userIds): void
    {
        DB::transaction(function () use ($groupId, $userIds): void {
            $group = $this->findOrFailTenantOwned($groupId, lock: true);
            $this->assertMutable($group);
            $userIds = array_values(array_unique(array_map('intval', $userIds)));
            $relationships = DB::table('tenant_customers')->join('users', 'users.id', '=', 'tenant_customers.user_id')
                ->where('tenant_customers.tenant_id', $group->tenant_id)
                ->where('users.is_guest', 0)->whereNull('users.deleted_by_user_at')
                ->whereIn('tenant_customers.user_id', $userIds)->pluck('tenant_customers.id', 'tenant_customers.user_id');
            if ($relationships->count() !== count($userIds)) {
                throw ValidationException::withMessages(['user_ids' => __('pricelist::app.user-groups.invalid-members')]);
            }
            $existing = DB::table('user_group_members')->where('user_group_id', $groupId)
                ->whereNotNull('tenant_customer_id')->whereNull('segment_version_id')
                ->whereIn('user_id', $userIds)->pluck('user_id')->map(fn ($id) => (int) $id)->all();
            $added = array_values(array_diff($userIds, $existing));
            $members = array_map(fn (int $userId) => [
                'user_group_id' => $groupId, 'user_id' => $userId, 'tenant_customer_id' => $relationships[$userId],
                'segment_version_id' => null, 'evaluated_at' => null,
            ], $userIds);
            DB::table('user_group_member_exclusions')->where('user_group_id', $groupId)
                ->whereIn('tenant_customer_id', $relationships->values()->all())->delete();
            DB::table('user_group_members')->upsert($members, ['user_group_id', 'user_id'], ['tenant_customer_id', 'segment_version_id', 'evaluated_at']);
            if ($added !== []) {
                $this->audit($group, 'user_group.members_added', ['user_ids' => $added]);
            }
        }, 3);
    }

    /**
     * Remove a single user from a group's membership.
     *
     * @return bool true when a membership row was deleted; false when the user
     *              was not a member of the group.
     */
    public function removeMember(int $groupId, int $userId): bool
    {
        return DB::transaction(function () use ($groupId, $userId): bool {
            $group = $this->findOrFailTenantOwned($groupId, lock: true);
            $this->assertMutable($group);
            $membership = DB::table('user_group_members')->where('user_group_id', $groupId)->where('user_id', $userId);
            $relationshipId = (clone $membership)->value('tenant_customer_id');
            if ($relationshipId !== null) {
                DB::table('user_group_member_exclusions')->insertOrIgnore([
                    'user_group_id' => $groupId, 'tenant_customer_id' => $relationshipId,
                ]);
            }
            $removed = $membership->delete();
            if ($removed > 0) {
                $this->audit($group, 'user_group.member_removed', ['user_id' => $userId]);
            }

            return $removed > 0;
        }, 3);
    }

    /**
     * Paginated list of a group's members.
     */
    public function getMembers(int $groupId, array $filters = [], int $perPage = 15): LengthAwarePaginator
    {
        $group = $this->findOrFailTenantOwned($groupId);

        $includeContactDetails = $filters['includeContactDetails'] ?? false;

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
            ->paginate(ApiPagination::limit($perPage))
            ->through(fn ($user): array => [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $includeContactDetails ? $user->email : null,
                'source' => $user->segment_version_id === null ? 'manual' : 'automatic',
                'evaluated_at' => $user->evaluated_at,
                'eligible' => $user->segment_version_id === null && $group->archived_at === null && (bool) $user->is_active && ! $user->blocked
                    && (bool) $user->store_active && ! $user->store_blocked,
            ]);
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

    /**
     * Resolve the group, enforcing tenant ownership for scoped guards.
     * Admin surface skips ownership (cross-tenant oversight).
     */
    protected function findOrFailTenantOwned(int $groupId, bool $lock = false): UserGroup
    {
        $query = UserGroup::withoutActiveScope();

        if (! $this->currentGuardIsAdmin()) {
            $tenantId = $this->resolvedTenantId();
            if ($tenantId === null) {
                throw (new ModelNotFoundException)->setModel(UserGroup::class, [$groupId]);
            }
            $query->where('tenant_id', $tenantId);
        }

        if ($lock) {
            $query->lockForUpdate();
        }

        return $query->findOrFail($groupId);
    }

    protected function currentGuardIsAdmin(): bool
    {
        return Auth::guard('admin-api')->check();
    }

    protected function resolvedTenantId(): ?int
    {
        return app(TenantContextInterface::class)->id();
    }

    private function assertMutable(UserGroup $group): void
    {
        if ($group->archived_at !== null) {
            throw ValidationException::withMessages(['group' => __('pricelist::app.user-groups.archived')]);
        }
    }

    private function audit(UserGroup $group, string $event, array $properties = []): void
    {
        app(AuditLogServiceInterface::class)->recordTransactional((int) $group->tenant_id, $event, $group, $properties, Auth::user());
    }
}
