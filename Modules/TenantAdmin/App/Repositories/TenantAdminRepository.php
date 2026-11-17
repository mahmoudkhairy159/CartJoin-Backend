<?php

declare(strict_types=1);

namespace Modules\TenantAdmin\App\Repositories;

use App\Support\PhoneNormalizer;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Modules\BaseModule\App\Repositories\CustomBaseRepository;
use Modules\TenantAdmin\App\Models\TenantAdmin;

class TenantAdminRepository extends CustomBaseRepository
{
    public function model(): string
    {
        return TenantAdmin::class;
    }

    public function activeAdminsForTenant(int $tenantId): Collection
    {
        return $this->model->newQuery()->where('tenant_id', $tenantId)->where('is_active', 1)->whereNull('deleted_by_user_at')->with('role')->get();
    }

    public function ownersForTenant(int $tenantId): Collection
    {
        return $this->model->newQuery()->where('tenant_id', $tenantId)->where('is_owner', 1)->where('is_active', 1)->whereNull('deleted_by_user_at')->get();
    }

    /**
     * Get all tenant admins for a specific tenant with filtering, relationships, and sorting
     *
     * @return Builder
     */
    public function getAllTenantAdmins(int $tenantId, array $filters = [], array $with = [], array $selected = [], ?string $sortBy = null, string $sortDirection = 'desc', array $withCount = [])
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

    public function setTenantAdminFcmToken(array $data)
    {
        return DB::transaction(function () use ($data) {
            $tenantAdmin = $this->model->findOrFail($data['tenant_admin_id'] ?? auth()->guard('tenant-api')->user()->id);

            // Delete existing token for this device if exists
            $tenantAdmin->fcmTokens()->where('device_id', $data['device_id'])->delete();

            // Create new token
            return $tenantAdmin->fcmTokens()->create($data);
        });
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
        return $this->model
            ->where('tenant_id', $tenantId)
            ->where(function ($query) use ($identity) {
                $query->where('email', $identity)->orWhere('username', $identity);
                $phone = PhoneNormalizer::normalizePhone($identity);
                if ($phone !== null) {
                    $query->orWhereIn('phone', [$identity, $phone, '+'.$phone]);
                }
            })
            ->first();
    }

    /**
     * Find a tenant admin by email, scoped to the resolved tenant. Used by
     * the forgot/verify/reset password flows (TENANCY-001).
     */
    public function findByEmailAndTenant(string $email, int $tenantId): ?TenantAdmin
    {
        return $this->findByIdentity($email, $tenantId);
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

    public function updatePassword(TenantAdmin $tenantAdmin, $password)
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
