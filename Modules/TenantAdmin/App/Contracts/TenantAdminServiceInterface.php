<?php

declare(strict_types=1);

namespace Modules\TenantAdmin\App\Contracts;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Modules\BaseModule\App\Contracts\BaseServiceInterface;

interface TenantAdminServiceInterface extends BaseServiceInterface
{
    public function listTenantAdmins(
        int $tenantId,
        array $filters = [],
        array $with = [],
        array $selected = [],
        ?string $sortBy = null,
        string $sortDirection = 'desc',
        int $perPage = 15,
        array $withCount = []
    ): LengthAwarePaginator;

    public function setTenantAdminFcmToken(array $data): mixed;

    public function deactivateAdmin(int $id): bool;

    public function restoreTenantAdminAccount(int $id): mixed;

    public function toggleIsActive(int $id): bool;

    
}
