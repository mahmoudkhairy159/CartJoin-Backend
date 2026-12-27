<?php

declare(strict_types=1);

namespace Modules\Tenant\App\Contracts;

use Illuminate\Support\Collection;
use Modules\Tenant\App\Models\TenantDomain;
use Modules\TenantAdmin\App\Models\TenantAdmin;

interface TenantDomainServiceInterface
{
    public function verifiedTenantId(string $hostname): ?int;

    public function canonicalUrl(int $tenantId): ?string;

    /**
     * @param  list<int>  $tenantIds
     * @return array<int, string>
     */
    public function canonicalUrls(array $tenantIds): array;

    /** @return Collection<int, TenantDomain> */
    public function list(int $tenantId): Collection;

    public function claim(int $tenantId, string $hostname, TenantAdmin $actor): TenantDomain;

    public function verify(int $tenantId, int $domainId, TenantAdmin $actor): TenantDomain;

    public function setPrimary(int $tenantId, int $domainId, TenantAdmin $actor): TenantDomain;

    public function revoke(int $tenantId, int $domainId, TenantAdmin $actor): TenantDomain;
}
