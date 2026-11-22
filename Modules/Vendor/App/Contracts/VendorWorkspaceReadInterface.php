<?php

declare(strict_types=1);

namespace Modules\Vendor\App\Contracts;

/** Read-only vendor workspace facts for consuming modules. */
interface VendorWorkspaceReadInterface
{
    /** Whether the tenant-vendor association is currently approved. */
    public function isApproved(int $tenantId, int $vendorId): bool;

    /** Whether the global vendor organization exists. */
    public function vendorExists(int $vendorId): bool;

    public function vendorActive(int $vendorId): bool;
}
