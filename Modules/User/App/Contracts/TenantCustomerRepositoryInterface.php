<?php

declare(strict_types=1);

namespace Modules\User\App\Contracts;

use Modules\User\App\Models\TenantCustomer;

interface TenantCustomerRepositoryInterface
{
    public function ensureRelationship(int $tenantId, int $userId): TenantCustomer;

    public function requireRelationship(?int $tenantId, int $userId): TenantCustomer;
}
