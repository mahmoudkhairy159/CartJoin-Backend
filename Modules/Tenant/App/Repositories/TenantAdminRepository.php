<?php

namespace Modules\Tenant\App\Repositories;

use Illuminate\Support\Facades\DB;
use Modules\Tenant\App\Models\TenantAdmin;
use Prettus\Repository\Eloquent\BaseRepository;

class TenantAdminRepository extends BaseRepository
{
    public function model()
    {
        return TenantAdmin::class;
    }

    /**
     * Get all tenants with filtering, relationships, and sorting
     *
     * @return \Illuminate\Database\Eloquent\Builder
     */
    public function getAll(array $filters = [], array $with = [], array $selected = [], ?string $sortBy = null, string $sortDirection = 'desc', array $withCount = [])
    {
        $query = $this->model->filter($filters);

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

    /**
     * Get all tenants with filtering, relationships, and sorting
     *
     * @return \Illuminate\Database\Eloquent\Builder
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

    /**
     * Get one tenant by ID with relationships and field selection
     *
     * @return TenantAdmin|null
     */
    public function getOneById(int $id, array $with = [], array $selected = [], array $withCount = [])
    {
        $query = $this->model->where('id', $id);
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

        return $query->first();
    }

    public function createOne(array $data)
    {
        return $this->model->create($data);
    }

    public function updateOne(array $data, $id)
    {
        $model = $this->model->findOrFail($id);

        return $model->update($data);
    }

    public function deleteOne($id)
    {
        $model = $this->model->findOrFail($id);
        if ($model->image) {
            $this->model->deleteFile($model->image);
        }

        return $model->delete();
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

    public function getTenantAdminNotificationSettings($tenantAdmin)
    {
        return $tenantAdmin->notificationSettings;
    }

    public function updateTenantAdminNotificationSettings($tenantAdmin, array $data)
    {
        return $tenantAdmin->notificationSettings()->updateOrCreate(
            ['tenant_admin_id' => $tenantAdmin->id],
            $data
        );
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
     * Find admin by identity (email or username)
     */
    public function findByIdentity(string $identity): ?TenantAdmin
    {
        return $this->model->where('email', $identity)
            ->orWhere('username', $identity)
            ->first();
    }

    public function deactivateAdmin(int $adminId): bool
    {
        return $this->update(['status' => 0], $adminId) !== false;
    }

    public function updatePassword(TenantAdmin $tenantAdmin, $password)
    {
        return $tenantAdmin->update([
            'password' => $password,
        ]);
    }

    /**
     * Delete tenant admin account (self-delete: sets deleted_by_user_at).
     *
     * @param int $id
     * @return bool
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
