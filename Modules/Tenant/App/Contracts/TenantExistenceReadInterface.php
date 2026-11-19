<?php

declare(strict_types=1);

namespace Modules\Tenant\App\Contracts;

/** Existence reads for the shared tenants registry, for consuming modules. */
interface TenantExistenceReadInterface
{
    public function exists(int $tenantId): bool;
}
