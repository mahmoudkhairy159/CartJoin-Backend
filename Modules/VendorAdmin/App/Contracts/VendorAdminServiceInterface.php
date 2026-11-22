<?php

declare(strict_types=1);

namespace Modules\VendorAdmin\App\Contracts;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Modules\BaseModule\App\Contracts\BaseServiceInterface;
use Modules\VendorAdmin\App\Models\VendorAdmin;

interface VendorAdminServiceInterface extends BaseServiceInterface
{
    /**
     * List vendor admins scoped to a specific vendor.
     */
    public function listVendorAdmins(
        int $vendorId,
        array $filters = [],
        array $with = [],
        array $selected = [],
        ?string $sortBy = null,
        string $sortDirection = 'desc',
        int $perPage = 15,
        array $withCount = []
    ): LengthAwarePaginator;

    public function toggleIsActive(int $id): bool;

    public function deactivateAdmin(int $id): bool;

    public function deleteOwnAccount(VendorAdmin $actor): bool;

    public function transferOwnership(VendorAdmin $actor, int $targetId, int $tenantId): void;

    public function restoreVendorAdminAccount(int $id);
}
