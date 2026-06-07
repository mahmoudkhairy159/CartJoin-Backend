<?php

namespace Modules\Tenant\App\Contracts;

interface TenantAdminServiceInterface
{
    public function list(array $filters = [], array $with = [], array $selected = [], ?string $sortBy = null, string $sortDirection = 'desc', $perPage = 15, array $withCount = []): \Illuminate\Contracts\Pagination\LengthAwarePaginator;

    public function listTenantAdmins($tenantId, array $filters = [], array $with = [], array $selected = [], ?string $sortBy = null, string $sortDirection = 'desc', $perPage = 15, array $withCount = []): \Illuminate\Contracts\Pagination\LengthAwarePaginator;

    public function create(array $data): \Modules\Tenant\App\Models\TenantAdmin;

    public function find(int $id, array $with = [], array $selected = [], array $withCount = []);

    public function update(int $id, array $data): \Modules\Tenant\App\Models\TenantAdmin;

    public function updatePassword(int $id, array $data): bool;

    public function delete(int $id): bool;

    /**
     * Set FCM token for tenant admin
     *
     * @return mixed
     */
    public function setTenantAdminFcmToken(array $data);

    /**
     * Get tenant admin notification settings
     *
     * @param  Modules\Tenant\App\Models\TenantAdmin  $tenantAdmin
     * @return mixed
     */
    public function getTenantAdminNotificationSettings($tenantAdmin);

    /**
     * Update tenant admin notification settings
     *
     * @param  Modules\Tenant\App\Models\TenantAdmin  $tenantAdmin
     * @return mixed
     */
    public function updateTenantAdminNotificationSettings($tenantAdmin, array $data);

    public function exportTenantAdmins(array $filters = [], int $chunkSize = 1000);

    /**
     * Dispatch import tenant admins job.
     *
     * @param  int|null  $tenantId  Optional tenant context (for tenant portal)
     */
    public function importTenantAdmins(\Illuminate\Http\UploadedFile $file, int $chunkSize = 500, ?int $tenantId = null, bool $override = true): array;

    /**
     * @return array{success: bool, message: string, data?: array<string, mixed>, errors?: array<int|string, mixed>}
     */
    public function validateImportTenantAdmins(\Illuminate\Http\UploadedFile $file, int $chunkSize = 500, ?int $tenantId = null, bool $override = true): array;

    public function deactivateAdmin(int $id): bool;

    /**
     * Restore tenant admin account (clear deleted_by_user_at).
     */
    public function restoreTenantAdminAccount(int $id);
}
