<?php

declare(strict_types=1);

namespace Modules\Vendor\App\Services;

use Modules\Vendor\App\Contracts\VendorWorkspaceReadInterface;
use Modules\Vendor\App\Repositories\TenantVendorRepository;
use Modules\Vendor\App\Repositories\VendorRepository;

final class VendorWorkspaceRead implements VendorWorkspaceReadInterface
{
    public function __construct(
        private readonly TenantVendorRepository $tenantVendors,
        private readonly VendorRepository $vendors,
    ) {}

    public function isApproved(int $tenantId, int $vendorId): bool
    {
        return $this->tenantVendors->isApproved($tenantId, $vendorId);
    }

    public function vendorExists(int $vendorId): bool
    {
        return $this->vendors->existsById($vendorId);
    }

    public function vendorActive(int $vendorId): bool
    {
        return $this->vendors->isActive($vendorId);
    }
}
