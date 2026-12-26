<?php

declare(strict_types=1);

namespace Modules\Commission\App\Contracts;

use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Collection;
use Modules\Commission\App\Models\CommissionAdjustment;
use Modules\Commission\App\Models\OrderItemCommission;

interface CommissionAdjustmentRepositoryInterface
{
    public function lockTenantForPosting(int $tenantId): void;

    public function findForManualRequest(int $tenantId, string $key, string $hash): ?CommissionAdjustment;

    public function reversalsForOriginal(OrderItemCommission $original): array;

    public function existsForRefundItem(int $tenantId, int $refundId, int $orderItemId): bool;

    public function recordedRefunds(int $tenantId, int $vendorId, int $currencyId, array $refundIds): array;

    public function persist(CommissionAdjustment $adjustment): void;

    public function vendorApproved(int $tenantId, int $vendorId): bool;

    public function originalForAdjustment(int $tenantId, int $vendorId, int $currencyId, int $id): ?OrderItemCommission;

    public function statementAdjustments(int $tenantId, int $vendorId, int $currencyId, string $from, string $to): iterable;

    public function eachReportingBatch(?int $tenantId, ?int $vendorId, string $from, string $to, callable $consume): void;

    public function settlementAdjustments(int $tenantId, int $vendorId, int $currencyId, string $from, string $to, ?QueryBuilder $postedAdjustments = null): Collection;

    public function reversalEvidence(int $tenantId, int $vendorId, int $currencyId, int $sourceId): Collection;

    public function forCommissions(int $tenantId, int $vendorId, int $currencyId, array $commissionIds): Collection;
}
