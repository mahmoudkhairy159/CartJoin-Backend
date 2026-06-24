<?php

namespace Modules\Tenant\App\Contracts;

use Modules\BaseModule\App\Contracts\BaseServiceInterface;

interface TenantAdminServiceInterface extends BaseServiceInterface
{
    public function listTenantAdmins($tenantId, array $filters = [], array $with = [], array $selected = [], ?string $sortBy = null, string $sortDirection = 'desc', $perPage = 15, array $withCount = []);

    public function updatePassword(int $id, array $data): bool;

    public function setTenantAdminFcmToken(array $data);

    public function getTenantAdminNotificationSettings($tenantAdmin);

    public function updateTenantAdminNotificationSettings($tenantAdmin, array $data);

    public function deactivateAdmin(int $id): bool;

    public function restoreTenantAdminAccount(int $id);

    public function toggleIsActive(int $id): bool;
}
