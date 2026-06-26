<?php

namespace Modules\Tenant\App\Contracts;

use Illuminate\Http\UploadedFile;
use Modules\BaseModule\App\Contracts\BaseServiceInterface;

interface TenantAdminServiceInterface extends BaseServiceInterface
{
    public function listTenantAdmins($tenantId, array $filters = [], array $with = [], array $selected = [], ?string $sortBy = null, string $sortDirection = 'desc', $perPage = 15, array $withCount = []);

    public function setTenantAdminFcmToken(array $data);

    public function getTenantAdminNotificationSettings($tenantAdmin);

    public function updateTenantAdminNotificationSettings($tenantAdmin, array $data);

    public function deactivateAdmin(int $id): bool;

    public function restoreTenantAdminAccount(int $id);

    public function toggleIsActive(int $id): bool;

    /**
     * Dispatch tenant admin import job.
     *
     * @return array{success: bool, message: string, data?: array<string, mixed>, errors?: array<int|string, mixed>}
     */
    public function import(UploadedFile $file, int $chunkSize = 500, ?int $tenantId = null, bool $override = true): array;

    /**
     * Validate tenant admin import without persisting (dry-run).
     *
     * @return array{success: bool, message: string, data?: array<string, mixed>, errors?: array<int|string, mixed>}
     */
    public function validateImport(UploadedFile $file, int $chunkSize = 500, ?int $tenantId = null, bool $override = true): array;
}
