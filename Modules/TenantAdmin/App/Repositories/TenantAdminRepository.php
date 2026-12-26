<?php

declare(strict_types=1);

namespace Modules\TenantAdmin\App\Repositories;

use App\Support\PhoneNormalizer;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Modules\BaseModule\App\Repositories\CustomBaseRepository;
use Modules\Notification\App\Contracts\NotificationPushEndpointRepositoryInterface;
use Modules\TenantAdmin\App\Contracts\TenantAdminRepositoryInterface;
use Modules\TenantAdmin\App\Models\TenantAdmin;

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

    public function identityMatches(string $identity, int $tenantId): Builder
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

    public function deactivateAdmin(int $adminId): bool
    {
        return $this->update(['is_active' => 0], $adminId) !== false;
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

        $this->model->where('tenant_id', $tenantId)->whereIn('id', $ownerIds)->update(['is_owner' => true]);
    }

    public function updatePassword(TenantAdmin $tenantAdmin, string $password): bool
    {
        return $tenantAdmin->update(['password' => $password]);
    }

    /**
     * Delete tenant admin account (self-delete: sets deleted_by_user_at).
     */
    public function deleteTenantAdminAccount(int $id): bool
    {
        $model = $this->model->find($id);
        if (! $model) {
            return false;
        }

        return $model->update(['deleted_by_user_at' => now()]);
    }

    /**
     * Restore tenant admin account (clear deleted_by_user_at).
     */
    public function restoreTenantAdminAccount(int $id): TenantAdmin
    {
        $model = $this->model->findOrFail($id);
        $model->update(['deleted_by_user_at' => null]);

        return $model;
    }
}
