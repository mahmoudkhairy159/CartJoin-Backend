<?php

declare(strict_types=1);

namespace Modules\Loyalty\App\Contracts;

interface LoyaltyReportingServiceInterface
{
    public function liability(int $tenantId): array;

    public function aging(int $tenantId, array $filters = []): array;

    public function engagement(int $tenantId, array $filters = []): array;

    public function reconciliation(int $tenantId): array;

    public function requestExport(int $tenantId, int $actorId, int $reportType, array $filters = []): array;

    public function showExport(int $tenantId, string $exportPublicId): array;

    public function downloadExport(int $tenantId, string $exportPublicId): array;

    public function platformOverview(array $filters = []): array;

    public function platformReconciliation(array $filters = []): array;

    /** @return list<int> */
    public function reconcilableTenantIds(?int $tenantId = null): array;

    public function platformRiskAlerts(array $filters = [], int $perPage = 15): array;
}
