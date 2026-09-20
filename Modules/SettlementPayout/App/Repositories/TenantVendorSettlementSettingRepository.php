<?php

declare(strict_types=1);

namespace Modules\SettlementPayout\App\Repositories;

use Modules\BaseModule\App\Repositories\CustomBaseRepository;
use Modules\SettlementPayout\App\Models\TenantVendorSettlementSetting;

/**
 * Concrete-only per project convention. Centralizes resolved tenant scope and
 * the unique (tenant_id, vendor_id) relationship lookup so a global tenant
 * scope can be adopted later without rewriting callers.
 */
class TenantVendorSettlementSettingRepository extends CustomBaseRepository
{
    public function model(): string
    {
        return TenantVendorSettlementSetting::class;
    }

    protected function fileFields(): array
    {
        return [];
    }

    public function findForRelationship(int $tenantId, int $vendorId, array $with = []): ?TenantVendorSettlementSetting
    {
        return TenantVendorSettlementSetting::where('tenant_id', $tenantId)
            ->where('vendor_id', $vendorId)
            ->with($with)
            ->first();
    }

    public function lockForRelationship(int $tenantId, int $vendorId): ?TenantVendorSettlementSetting
    {
        return TenantVendorSettlementSetting::where('tenant_id', $tenantId)
            ->where('vendor_id', $vendorId)
            ->lockForUpdate()
            ->first();
    }

    public function listForTenant(int $tenantId, array $filters = [], int $perPage = 15, array $with = [])
    {
        return TenantVendorSettlementSetting::where('tenant_id', $tenantId)
            ->with($with)
            ->filter($filters)
            ->orderByDesc('updated_at')
            ->paginate($perPage);
    }
}
