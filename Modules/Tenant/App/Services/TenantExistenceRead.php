<?php

declare(strict_types=1);

namespace Modules\Tenant\App\Services;

use Modules\Tenant\App\Contracts\TenantExistenceReadInterface;
use Modules\Tenant\App\Contracts\TenantRepositoryInterface;

final class TenantExistenceRead implements TenantExistenceReadInterface
{
    public function __construct(private readonly TenantRepositoryInterface $tenants) {}

    public function exists(int $tenantId): bool
    {
        return $this->tenants->existsById($tenantId);
    }
}
