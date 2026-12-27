<?php

declare(strict_types=1);

namespace Modules\Tenant\App\Repositories;

use Illuminate\Support\Collection;
use Modules\Tenant\App\Contracts\TenantDomainRepositoryInterface;
use Modules\Tenant\App\Enums\TenantDomainStatus;
use Modules\Tenant\App\Models\TenantDomain;
use Prettus\Repository\Eloquent\BaseRepository;

final class TenantDomainRepository extends BaseRepository implements TenantDomainRepositoryInterface
{
    public function model(): string
    {
        return TenantDomain::class;
    }

    public function verifiedTenantId(string $hostname): ?int
    {
        $id = TenantDomain::withoutGlobalScopes()->useWritePdo()->where('verified_hostname', $hostname)
            ->where('status', TenantDomainStatus::VERIFIED->value)->value('tenant_id');

        return $id === null ? null : (int) $id;
    }

    public function primaryHosts(array $tenantIds): array
    {
        if ($tenantIds === []) {
            return [];
        }

        return TenantDomain::query()->whereIn('tenant_id', $tenantIds)
            ->whereColumn('primary_tenant_id', 'tenant_id')
            ->where('status', TenantDomainStatus::VERIFIED->value)
            ->pluck('hostname', 'tenant_id')->all();
    }

    public function listForTenant(int $tenantId): Collection
    {
        return TenantDomain::query()->where('tenant_id', $tenantId)->orderBy('id')->get();
    }

    public function findForTenant(int $tenantId, int $id, bool $lock = false): TenantDomain
    {
        return TenantDomain::query()->where('tenant_id', $tenantId)->whereKey($id)
            ->when($lock, fn ($query) => $query->lockForUpdate())->firstOrFail();
    }

    public function lockClaim(int $tenantId, string $hostname): ?TenantDomain
    {
        return TenantDomain::query()->where('tenant_id', $tenantId)->where('hostname', $hostname)->lockForUpdate()->first();
    }

    public function saveDomain(int $tenantId, ?TenantDomain $domain, array $changes): TenantDomain
    {
        $domain ??= new TenantDomain(['tenant_id' => $tenantId]);
        if ((int) $domain->tenant_id !== $tenantId) {
            throw new \LogicException('A domain cannot move between tenants.');
        }

        if (! $domain->forceFill(['tenant_id' => $tenantId] + $changes)->save()) {
            throw new \RuntimeException('Tenant domain write was rejected.');
        }

        return $domain;
    }

    public function clearPrimary(int $tenantId): void
    {
        TenantDomain::query()->where('tenant_id', $tenantId)->where('primary_tenant_id', $tenantId)
            ->update(['primary_tenant_id' => null]);
    }
}
