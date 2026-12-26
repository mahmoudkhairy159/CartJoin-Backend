<?php

declare(strict_types=1);

namespace Modules\VendorAdmin\App\Contracts;

use Modules\BaseModule\App\Contracts\CrudRepositoryInterface;
use Modules\VendorAdmin\App\Models\VendorRole;

interface VendorRoleRepositoryInterface extends CrudRepositoryInterface
{
    public function lockForVendor(int $vendorId, int $id): ?VendorRole;

    public function assignedToOwner(VendorRole $role): bool;

    public function assignedIncludingRemoved(VendorRole $role): bool;
}
