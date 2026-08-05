<?php

declare(strict_types=1);

namespace Modules\Commission\App\Contracts;

use Modules\Commission\App\DTOs\CommissionAdjustmentData;
use Modules\Commission\App\DTOs\ResolvedRate;
use Modules\Commission\App\Models\CommissionAdjustment;
use Modules\Commission\App\Models\OrderItemCommission;
use Modules\Refund\App\Models\Refund;

/**
 * Façade other modules bind against. The implementation holds no
 * calculation logic — it delegates to resolver/builder/calculator/actions.
 */
interface CommissionServiceInterface
{
    public function resolveRate(int $tenantId, int $vendorId, ?int $productId = null, ?int $categoryId = null): ResolvedRate;

    /**
     * @return array<string, mixed>
     */
    public function preview(int $tenantId, int $vendorId, array $input): array;

    /**
     * @return OrderItemCommission[]
     */
    public function captureForOrder(int $orderId): array;

    public function captureForOrderItem(int $orderItemId): ?OrderItemCommission;

    /**
     * @return CommissionAdjustment[]
     */
    public function reverse(Refund $refund): array;

    public function recordAdjustment(CommissionAdjustmentData $data): CommissionAdjustment;

    /**
     * @return array<string, mixed>
     */
    public function settlementTotals(int $tenantId, int $vendorId, int $currencyId, string $from, string $to): array;

    public function markSettled(int $tenantId, int $vendorId, int $currencyId, string $from, string $to): int;

    /**
     * Enumerate the eligible commission + adjustment source rows for a
     * settlement window, as a stable sanitized shape consumed by downstream
     * settlement modules. Each entry is:
     *   { id: int, kind: 'commission'|'adjustment', amount: string, effective_at: string }
     *
     * Only unsettled (pending/available) commissions are included; settled
     * rows are excluded so a window cannot be settled twice.
     *
     * @return list<array{id: int, kind: string, amount: string, effective_at: string}>
     */
    public function settlementSources(int $tenantId, int $vendorId, int $currencyId, string $from, string $to): array;
}
