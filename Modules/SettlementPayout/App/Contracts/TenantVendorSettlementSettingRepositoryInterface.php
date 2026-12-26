<?php

declare(strict_types=1);

namespace Modules\SettlementPayout\App\Contracts;

use Carbon\CarbonImmutable;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Modules\SettlementPayout\App\Models\TenantVendorSettlementSetting;

interface TenantVendorSettlementSettingRepositoryInterface
{
    public function approved(int $tenantId, int $vendorId): bool;

    public function eligibleForTransfer(int $tenantId, int $vendorId, bool $lock): bool;

    public function findForRelationship(int $tenantId, int $vendorId, array $with = []): ?TenantVendorSettlementSetting;

    public function lockForRelationship(int $tenantId, int $vendorId): ?TenantVendorSettlementSetting;

    public function listForTenant(int $tenantId, array $filters = [], int $perPage = 15, array $with = []): LengthAwarePaginator;

    public function saveTerms(TenantVendorSettlementSetting $setting, array $attributes): TenantVendorSettlementSetting;

    public function advanceSchedule(TenantVendorSettlementSetting $setting, CarbonImmutable $through): void;
}
