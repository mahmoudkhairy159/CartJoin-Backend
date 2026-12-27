<?php

declare(strict_types=1);

namespace Modules\Tenant\App\Contracts;

use Illuminate\Support\Collection;
use Modules\Tenant\App\Models\TenantDomain;

interface TenantDomainRepositoryInterface
{
    public function verifiedTenantId(string $hostname): ?int;

    /**
     * @param  list<int>  $tenantIds
     * @return array<int, string>
     */
    public function primaryHosts(array $tenantIds): array;

    public function listForTenant(int $tenantId): Collection;

    public function findForTenant(int $tenantId, int $id, bool $lock = false): TenantDomain;

    public function lockClaim(int $tenantId, string $hostname): ?TenantDomain;

    public function saveDomain(int $tenantId, ?TenantDomain $domain, array $changes): TenantDomain;

    public function clearPrimary(int $tenantId): void;
}
