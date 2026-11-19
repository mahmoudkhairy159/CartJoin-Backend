<?php

declare(strict_types=1);

namespace Modules\Vendor\App\Contracts;

use Carbon\CarbonImmutable;
use Modules\Vendor\App\Models\TenantVendor;

interface MerchantWorkspaceLifecycleRepositoryInterface
{
    public function joined(TenantVendor $association, bool $initialStatusProven = false): void;

    public function statusChanged(TenantVendor $association, string $sourceKey): void;

    public function deletingTenant(int $tenantId, CarbonImmutable $observedAt): void;

    public function deletedTenant(int $tenantId, CarbonImmutable $observedAt): void;

    public function batch(?int $tenantId, ?int $vendorId, CarbonImmutable $from, CarbonImmutable $to, CarbonImmutable $asOf, int $afterId, int $limit): array;

    public function summaries(int $tenantId, array $vendorIds, CarbonImmutable $asOf): array;

    public function coverage(?int $tenantId, ?int $vendorId, CarbonImmutable $asOf, ?CarbonImmutable $from = null): array;
}
