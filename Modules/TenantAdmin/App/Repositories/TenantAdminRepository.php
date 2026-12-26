<?php

declare(strict_types=1);

namespace Modules\TenantAdmin\App\Repositories;

use App\Support\PhoneNormalizer;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Modules\Admin\App\Models\Admin;
use Modules\BaseModule\App\Repositories\CustomBaseRepository;
use Modules\Notification\App\Contracts\NotificationPushEndpointRepositoryInterface;
use Modules\Tenant\App\Models\Tenant;
use Modules\TenantAdmin\App\Contracts\TenantAdminRepositoryInterface;
use Modules\TenantAdmin\App\Enums\TenantAdminExportJobStatus;
use Modules\TenantAdmin\App\Enums\TenantAdminExportJobType;
use Modules\TenantAdmin\App\Models\TenantAdmin;
use Modules\TenantAdmin\App\Models\TenantAdminExportJob;

class TenantAdminRepository extends CustomBaseRepository implements TenantAdminRepositoryInterface
{
    public function lockEligibleStaff(int $tenantId, int $id): ?TenantAdmin
    {
        return TenantAdmin::query()->where('tenant_id', $tenantId)->eligible()->lockForUpdate()->find($id);
    }

    public function clearContactCodes(TenantAdmin $actor): void
    {
        $actor->otps()->delete();
    }

    public function workspaceId(int $id): int
    {
        return (int) TenantAdmin::query()->findOrFail($id)->tenant_id;
    }

    public function updateProfile(TenantAdmin $actor, array $attributes): TenantAdmin
    {
        return $this->update($attributes, $actor->id);
    }

    public function model(): string
    {
        return TenantAdmin::class;
    }

    protected function fileFields(): array
    {
        return [];
    }

    public function activeAdminsForTenant(int $tenantId): Collection
    {
        return $this->model->newQuery()->where('tenant_id', $tenantId)->eligible()
            ->where('branch_access_restricted', 0)->with('role')->get();
    }

    public function ownersForTenant(int $tenantId): Collection
    {
        return $this->model->newQuery()->where('tenant_id', $tenantId)->where('is_owner', 1)->eligible()->get();
    }

    /**
     * Get all tenant admins for a specific tenant with filtering, relationships, and sorting
     */
    public function getAllTenantAdmins(int $tenantId, array $filters = [], array $with = [], array $selected = [], ?string $sortBy = null, string $sortDirection = 'desc', array $withCount = []): Builder
    {
        $query = $this->model->where('tenant_id', $tenantId)->filter($filters);

        // Apply field selection
        if (! empty($selected)) {
            $query->select($selected);
        }
        // Apply relationships
        if (! empty($with)) {
            $query->with($with);
        }

        // Apply withCount
        if (! empty($withCount)) {
            $query->withCount($withCount);
        }

        // Apply sorting
        if ($sortBy) {
            $query->orderBy($sortBy, $sortDirection);
        } else {
            $query->orderBy('created_at', $sortDirection);
        }

        return $query;
    }

    public function setTenantAdminFcmToken(array $data): bool
    {
        $tenantAdmin = $this->model->findOrFail(auth()->guard('tenant-api')->id());
        $endpoints = app(NotificationPushEndpointRepositoryInterface::class);

        return $endpoints->register($tenantAdmin, $data, staffSession: $endpoints->staffSession('tenant-api'));
    }

    /**
     * Get drivers count for export estimation
     */
    public function getTenantAdminsCountForExport(array $filters = []): int
    {
        $query = $this->model->newQuery();

        // Apply filters if provided
        if (! empty($filters)) {
            $query = $this->filter($filters);
        }

        return $query->count();
    }

    /**
     * Find a tenant admin by identity (email or username).
     *
     * TENANCY-001 — identity is unique per tenant, not globally, so every
     * caller must pass the pre-authentication-resolved tenant id (never a
     * request-body value). Without it this would return whichever duplicate
     * row the database orders first across tenants.
     */
    public function findByIdentity(string $identity, int $tenantId): ?TenantAdmin
    {
        $matches = $this->identityMatches($identity, $tenantId)->limit(2)->get();

        return $matches->count() === 1 ? $matches->first() : null;
    }

    private function identityMatches(string $identity, int $tenantId): Builder
    {
        $phone = PhoneNormalizer::normalizePhone($identity);

        return $this->model
            ->where('tenant_id', $tenantId)
            ->where(function ($query) use ($identity, $phone) {
                $query->where('email', $identity)->orWhere('username', $identity);
                if ($phone !== null) {
                    $query->orWhereIn('phone', [$identity, $phone, '+'.$phone]);
                }
            });
    }

    /**
     * Find a tenant admin by email, scoped to the resolved tenant. Used by
     * the forgot/verify/reset password flows (TENANCY-001).
     */
    public function findByEmailAndTenant(string $email, int $tenantId): ?TenantAdmin
    {
        return $this->model->newQuery()->where('tenant_id', $tenantId)->where('email', $email)->first();
    }

    /**
     * Demote every admin on the tenant. Paired with {@see setOwners()} inside
     * one transaction by the owning service — never called standalone.
     */
    public function clearOwners(int $tenantId): void
    {
        $this->model->where('tenant_id', $tenantId)->update(['is_owner' => false]);
    }

    /**
     * Promote the given admin ids. Callers must have already validated that
     * every id belongs to $tenantId.
     */
    public function setOwners(int $tenantId, array $ownerIds): void
    {
        if ($ownerIds === []) {
            return;
        }

        $affected = $this->model->where('tenant_id', $tenantId)->whereIn('id', $ownerIds)->update(['is_owner' => true]);
        if ($affected !== count(array_unique($ownerIds))) {
            throw new \RuntimeException('Tenant owners were not saved.');
        }
    }

    public function updatePassword(TenantAdmin $tenantAdmin, string $password): bool
    {
        return $tenantAdmin->update(['password' => $password]);
    }

    public function identityInUse(string $value, int $tenantId, ?int $exceptId = null): bool
    {
        return $this->identityMatches($value, $tenantId)
            ->when($exceptId !== null, fn ($query) => $query->where('id', '!=', $exceptId))->exists();
    }

    public function lockTenants(int ...$tenantIds): void
    {
        DB::table('tenants')->whereIn('id', $tenantIds)->orderBy('id')->lockForUpdate()->get(['id']);
    }

    public function tenantForOwnership(int $tenantId): Tenant
    {
        return Tenant::withoutActiveScope()->findOrFail($tenantId);
    }

    public function lockWorkspaceAdmin(int $tenantId, int $adminId): ?TenantAdmin
    {
        return TenantAdmin::query()->where('tenant_id', $tenantId)->eligible()->where('branch_access_restricted', 0)
            ->with(['role' => fn ($role) => $role->where('tenant_id', $tenantId)->lockForUpdate()])
            ->lockForUpdate()->find($adminId);
    }

    public function activePlatformAdmin(int $actorId): ?Admin
    {
        return Admin::query()->where('is_active', 1)->where('blocked', 0)->with('role')->find($actorId);
    }

    public function lockStaff(int $tenantId, int $id): TenantAdmin
    {
        return TenantAdmin::query()->where('tenant_id', $tenantId)->lockForUpdate()->findOrFail($id);
    }

    public function lockOwnerIds(int $tenantId): array
    {
        return TenantAdmin::query()->where('tenant_id', $tenantId)->where('is_owner', 1)
            ->orderBy('id')->lockForUpdate()->pluck('id')->map(fn ($id): int => (int) $id)->all();
    }

    public function hasAnotherOwner(TenantAdmin $admin): bool
    {
        return TenantAdmin::query()->where('tenant_id', $admin->tenant_id)->eligible()->where('branch_access_restricted', 0)
            ->where('is_owner', 1)->where('id', '!=', $admin->id)->lockForUpdate()->first(['id']) !== null;
    }

    public function saveAddress(TenantAdmin $admin, array $attributes): void
    {
        $address = $admin->address()->where('tenant_id', $admin->tenant_id)->lockForUpdate()->firstOrNew();
        if (! $address->fill(['tenant_id' => $admin->tenant_id, 'admin_id' => $admin->id] + $attributes)->save()) {
            throw new \RuntimeException('Tenant staff address was not saved.');
        }
    }

    public function withAddress(TenantAdmin $admin): TenantAdmin
    {
        return TenantAdmin::query()->where('tenant_id', $admin->tenant_id)
            ->with(['address' => fn ($query) => $query->where('tenant_id', $admin->tenant_id)])
            ->findOrFail($admin->id);
    }

    public function saveAccountState(TenantAdmin $admin, array $changes): void
    {
        if (! $admin->update($changes)) {
            throw new \RuntimeException('Tenant staff account was not saved.');
        }
    }

    public function rowsForExport(TenantAdminExportJob $job): Builder
    {
        if (! $job->exists || $job->type !== TenantAdminExportJobType::EXPORT
            || $job->status !== TenantAdminExportJobStatus::PROCESSING || $job->requester_id < 1) {
            throw new AuthorizationException;
        }

        // The worker reauthorizes before and after writing. It has no request guard.
        $filters = $job->filters_snapshot ?? [];
        $query = TenantAdmin::query()->with('tenant');
        if ($job->requester_guard === 'tenant-api' && $job->tenant_id > 0) {
            unset($filters['tenant_id'], $filters['tenantId']);
            $query->where('tenant_id', $job->tenant_id)
                ->with(['role' => fn ($role) => $role->where('tenant_id', $job->tenant_id)]);
        } elseif ($job->requester_guard === 'admin-api') {
            $query->with('role');
        } else {
            throw new AuthorizationException;
        }

        return $query->filter($filters)->orderByDesc('id');
    }
}
