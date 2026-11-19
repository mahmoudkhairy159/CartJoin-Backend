<?php

declare(strict_types=1);

namespace Modules\Commission\App\Services;

use App\Contracts\Tenancy\TenantContextInterface;
use Modules\Commission\App\Actions\CreateCommissionAdjustmentAction;
use Modules\Commission\App\Actions\CreateOrderItemCommissionAction;
use Modules\Commission\App\Actions\ReverseCommissionAction;
use Modules\Commission\App\Contracts\CommissionServiceInterface;
use Modules\Commission\App\DTOs\CommissionAdjustmentData;
use Modules\Commission\App\DTOs\ResolvedRate;
use Modules\Commission\App\Models\CommissionAdjustment;
use Modules\Commission\App\Models\OrderItemCommission;
use Modules\Commission\App\Queries\CommissionSettlementQuery;
use Modules\Commission\App\Resolvers\CommissionRuleResolver;
use Modules\Order\App\Models\Order;
use Modules\Order\App\Models\OrderItem;
use Modules\Refund\App\Models\Refund;

/**
 * Façade — delegation only, no calculation logic.
 */
final class CommissionService implements CommissionServiceInterface
{
    public function __construct(
        private readonly CommissionRuleResolver $resolver,
        private readonly CommissionPreviewService $previewService,
        private readonly CreateOrderItemCommissionAction $captureAction,
        private readonly ReverseCommissionAction $reverseAction,
        private readonly CreateCommissionAdjustmentAction $adjustmentAction,
        private readonly CommissionSettlementQuery $settlementQuery,
    ) {}

    public function resolveRate(int $tenantId, int $vendorId, ?int $productId = null, ?int $categoryId = null): ResolvedRate
    {
        return $this->resolver->resolve($tenantId, $vendorId, $productId, $categoryId);
    }

    public function preview(int $tenantId, int $vendorId, array $input): array
    {
        return $this->previewService->preview($tenantId, $vendorId, $input);
    }

    public function captureForOrder(int $orderId): array
    {
        $order = Order::with('items.product')->find($orderId);
        if ($order === null) {
            return [];
        }

        $captured = [];
        foreach ($order->items as $item) {
            $commission = $this->captureAction->execute($item);
            if ($commission !== null) {
                $captured[] = $commission;
            }
        }

        return $captured;
    }

    public function captureForOrderItem(int $orderItemId): ?OrderItemCommission
    {
        $item = OrderItem::with('product')->find($orderItemId);
        if ($item === null) {
            return null;
        }

        return $this->captureAction->execute($item);
    }

    public function reverse(Refund $refund): array
    {
        return $this->reverseAction->execute($refund);
    }

    public function recordAdjustment(CommissionAdjustmentData $data): CommissionAdjustment
    {
        return $this->adjustmentAction->execute($data);
    }

    public function settlementTotals(int $tenantId, int $vendorId, int $currencyId, string $from, string $to): array
    {
        return $this->settlementQuery->totals($tenantId, $vendorId, $currencyId, $from, $to);
    }

    public function feeSummary(OrderItemCommission $commission): array
    {
        abort_unless(app(TenantContextInterface::class)->id() === null || app(TenantContextInterface::class)->id() === (int) $commission->tenant_id, 404);

        return $this->settlementQuery->recordSummary($commission);
    }

    public function markSettled(int $tenantId, int $vendorId, int $currencyId, string $from, string $to): int
    {
        return $this->settlementQuery->markSettled($tenantId, $vendorId, $currencyId, $from, $to);
    }

    public function settlementSources(int $tenantId, int $vendorId, int $currencyId, string $from, string $to): array
    {
        return $this->settlementQuery->sources($tenantId, $vendorId, $currencyId, $from, $to);
    }
}
