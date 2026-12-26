<?php

declare(strict_types=1);

namespace Modules\Commission\App\Contracts;

use DateTimeInterface;
use Illuminate\Support\Collection;
use Modules\Commission\App\DTOs\CommissionAdjustmentData;
use Modules\Commission\App\DTOs\ResolvedRate;
use Modules\Commission\App\DTOs\SettlementSourceSelection;
use Modules\Commission\App\Models\CommissionAdjustment;
use Modules\Commission\App\Models\OrderItemCommission;
use Modules\Refund\App\Models\Refund;

/**
 * Façade other modules bind against. The implementation holds no
 * calculation logic — it delegates to resolver/builder/calculator/actions.
 */
interface CommissionServiceInterface
{
    public function resolveRate(
        int $tenantId,
        int $vendorId,
        ?int $productId = null,
        ?int $categoryId = null,
        ?int $currencyId = null,
        ?DateTimeInterface $asOf = null,
    ): ResolvedRate;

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

    public function feeSummaries(Collection $commissions): array;

    /** @return array{net_after_adjustments: ?string, manual_vendor_adjustments: string, complete: bool} */
    public function feeSummary(OrderItemCommission $commission): array;

    /**
     * @return array<string, mixed>
     */
    public function settlementTotals(int $tenantId, int $vendorId, int $currencyId, string $from, string $to): array;

    public function markSettled(int $tenantId, int $vendorId, int $currencyId, array $commissionIds): int;

    public function hasFundedCaptureFailures(int $tenantId, int $vendorId, int $currencyId, string $from, string $to): bool;

    /**
     * Vendor-payable effects: sale(+gross), commission(-fee), refund(-gross),
     * commission_reversal(+reversed fee), coupon_funding(+store subsidy),
     * coupon_funding_reversal(-reversed subsidy), price_list_funding(+contract subsidy),
     * price_list_funding_reversal(-reversed contract subsidy), manual_adjustment(existing signed value).
     * Distinct stable keys are defined by kind+id; every source retains its original order reference.
     * Pending/unfunded snapshots are excluded. Caller owns exactly-once statement line acceptance.
     *
     * Only statement generation should request replay, while holding the tenant posting lock.
     *
     * @return list<array{id:int,kind:string,amount:string,effective_at:string,order_id:?int,order_item_id?:?int,refund_id?:?int,commission_id?:?int,source_settlement_id?:?int}>
     */
    public function settlementSources(int $tenantId, int $vendorId, int $currencyId, string $from, string $to, bool $replayMissingReversals = false, ?SettlementSourceSelection $selection = null): array;
}
