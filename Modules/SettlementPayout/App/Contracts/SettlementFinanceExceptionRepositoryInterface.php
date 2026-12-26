<?php

declare(strict_types=1);

namespace Modules\SettlementPayout\App\Contracts;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Modules\SettlementPayout\App\Enums\SettlementExceptionReason;
use Modules\SettlementPayout\App\Models\SettlementFinanceException;

interface SettlementFinanceExceptionRepositoryInterface
{
    public function lockTenantForReview(int $tenantId): void;

    public function listForTenant(int $tenantId, array $filters, int $perPage, int $page): LengthAwarePaginator;

    public function findForTenant(int $tenantId, int $id, bool $lock = false): SettlementFinanceException;

    public function loadReviewHistory(SettlementFinanceException $exception): SettlementFinanceException;

    public function recordDetection(
        int $tenantId,
        int $vendorId,
        int $currencyId,
        SettlementExceptionReason $reason,
        int $sourceId,
        ?int $orderId,
        ?int $orderItemId,
        ?string $from = null,
        ?string $to = null,
    ): void;

    public function recordReview(SettlementFinanceException $exception, array $review): void;
}
