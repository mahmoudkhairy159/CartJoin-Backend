<?php

declare(strict_types=1);

namespace Modules\SettlementPayout\App\Contracts;

use Carbon\CarbonImmutable;
use Modules\SettlementPayout\App\DTOs\SettlementPeriod;
use Modules\SettlementPayout\App\Models\TenantVendorSettlementSetting;

/**
 * Per-relationship settlement schedule management and due-period resolution.
 * Tenant identity is always resolved from context, never the request body.
 */
interface SettlementSettingServiceInterface
{
    public function get(int $tenantId, int $vendorId, array $with = []): ?TenantVendorSettlementSetting;

    public function listForTenant(int $tenantId, array $filters = [], int $perPage = 15, array $with = []);

    /**
     * Create or update the schedule for one tenant/vendor relationship.
     *
     * @param  array<string, mixed>  $data
     */
    public function upsert(int $tenantId, int $vendorId, array $data): TenantVendorSettlementSetting;

    /**
     * Resolve the period that is currently due for the relationship, or null
     * for manual / no due period.
     */
    public function resolveDuePeriod(int $tenantId, int $vendorId): ?SettlementPeriod;

    public function advanceDueSchedule(int $tenantId, int $vendorId, CarbonImmutable $cutoff): bool;

    /**
     * Resolve an explicit period for ad-hoc/manual generation.
     */
    public function resolvePeriodForWindow(int $tenantId, int $vendorId, string $from, string $to, ?int $currencyId = null): SettlementPeriod;
}
