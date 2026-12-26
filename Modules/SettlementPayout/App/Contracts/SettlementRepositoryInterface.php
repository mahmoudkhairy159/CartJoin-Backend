<?php

declare(strict_types=1);

namespace Modules\SettlementPayout\App\Contracts;

use Illuminate\Support\LazyCollection;
use Modules\SettlementPayout\App\DTOs\SettlementGenerationData;
use Modules\SettlementPayout\App\Models\Settlement;

interface SettlementRepositoryInterface
{
    public function lockTenant(int $tenantId): void;

    public function hasTenantFinancialHistory(int $tenantId): bool;

    public function unpostedPayoutReturns(int $tenantId, int $vendorId, int $currencyId, string $end): iterable;

    public function pendingCarries(int $tenantId, int $vendorId, int $currencyId, string $before): LazyCollection;

    public function findScoped(int $tenantId, int $id, array $with = []): ?Settlement;

    public function findScopedForVendor(int $tenantId, int $vendorId, int $id, array $with = []): ?Settlement;

    public function lockScoped(int $tenantId, int $id): ?Settlement;

    public function findLastClosed(int $tenantId, int $vendorId, int $currencyId): ?Settlement;

    public function findOverlap(int $tenantId, int $vendorId, int $currencyId, string $periodStart, string $periodEnd, ?int $excludeId = null): ?Settlement;

    public function listScoped(int $tenantId, array $filters = [], int $perPage = 15, array $with = []);

    public function listScopedForVendor(int $tenantId, int $vendorId, array $filters = [], int $perPage = 15, array $with = []);

    public function listAll(array $filters = [], int $perPage = 15, array $with = []);

    public function findForAdmin(int $id, array $with = []): ?Settlement;

    public function latestNumber(int $tenantId): ?string;

    public function persist(Settlement $record): void;

    public function findExactPeriod(SettlementGenerationData $data): ?Settlement;

    public function deliveryTimes(int $tenantId, array $orderIds): array;

    public function earlierClosedPeriods(int $tenantId, int $vendorId, int $currencyId, string $before): LazyCollection;

    public function reload(Settlement $statement): Settlement;
}
