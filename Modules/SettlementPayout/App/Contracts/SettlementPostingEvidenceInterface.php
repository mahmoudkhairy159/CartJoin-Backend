<?php

declare(strict_types=1);

namespace Modules\SettlementPayout\App\Contracts;

interface SettlementPostingEvidenceInterface
{
    public function assertCustody(int $tenantId, array $orderIds, array $refundIds, ?string $periodEnd = null): void;

    public function assertRefundCoverage(int $tenantId, array $orderIds): void;

    public function assertSharedMovementCoverage(int $tenantId, array $orderIds): void;

    public function pendingDebits(int $tenantId, int $vendorId, int $currencyId): string;

    public function postingSources(int $tenantId, int $vendorId, int $currencyId, string $end, array $refundAmounts): iterable;

    public function markPosted(int $tenantId, int $id): void;

    public function wasPosted(int $tenantId, int $id): bool;
}
