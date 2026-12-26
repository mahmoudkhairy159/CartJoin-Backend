<?php

declare(strict_types=1);

namespace Modules\VendorAdmin\App\Repositories;

use Modules\BaseModule\App\Repositories\CustomBaseRepository;
use Modules\VendorAdmin\App\Contracts\VendorRoleRepositoryInterface;
use Modules\VendorAdmin\App\Models\VendorRole;

class VendorRoleRepository extends CustomBaseRepository implements VendorRoleRepositoryInterface
{
    public function lockForVendor(int $vendorId, int $id): ?VendorRole
    {
        return VendorRole::query()->where('vendor_id', $vendorId)->lockForUpdate()->find($id);
    }

    public function model(): string
    {
        return VendorRole::class;
    }

    public function fileFields(): array
    {
        return [];
    }

    public function assignedToOwner(VendorRole $role): bool
    {
        return $role->vendorAdmins()->where('vendor_id', $role->vendor_id)->where('is_owner', 1)->exists();
    }

    public function assignedIncludingRemoved(VendorRole $role): bool
    {
        return $role->vendorAdmins()->withRemoved()->exists();
    }
}
