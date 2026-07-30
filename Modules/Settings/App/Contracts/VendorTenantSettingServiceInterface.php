<?php

declare(strict_types=1);

namespace Modules\Settings\App\Contracts;

interface VendorTenantSettingServiceInterface
{
    /**
     * Read-only commercial terms for one (vendor, tenant) pair (REQ-032-004).
     *
     * Returns null when no `tenant_vendors` row exists for the pair — the
     * caller maps that to 404, never 403 (anti-enumeration).
     *
     * @return array<string, mixed>|null
     */
    public function termsFor(int $vendorId, int $tenantId): ?array;
}
