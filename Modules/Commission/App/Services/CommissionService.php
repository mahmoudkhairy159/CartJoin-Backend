<?php

declare(strict_types=1);

namespace Modules\Commission\App\Services;

use App\Contracts\Tenancy\TenantContextInterface;
use DateTimeInterface;
use Illuminate\Support\Collection;
use Modules\Commission\App\Actions\CreateCommissionAdjustmentAction;
use Modules\Commission\App\Actions\CreateOrderItemCommissionAction;
use Modules\Commission\App\Actions\ReverseCommissionAction;
use Modules\Commission\App\Contracts\CommissionPreviewServiceInterface;
use Modules\Commission\App\Contracts\CommissionServiceInterface;
use Modules\Commission\App\Contracts\OrderItemCommissionRepositoryInterface;
use Modules\Commission\App\DTOs\CommissionAdjustmentData;
use Modules\Commission\App\DTOs\ResolvedRate;
use Modules\Commission\App\DTOs\SettlementSourceSelection;
use Modules\Commission\App\Exceptions\CommissionConfigurationException;
use Modules\Commission\App\Models\CommissionAdjustment;
use Modules\Commission\App\Models\OrderItemCommission;
use Modules\Commission\App\Queries\CommissionSettlementQuery;
use Modules\Commission\App\Resolvers\CommissionRuleResolver;
use Modules\Order\App\Enums\OrderStatus;
use Modules\Order\App\Models\Order;
use Modules\Refund\App\Models\Refund;

/**
 * Façade — delegation only, no calculation logic.
 */
final class CommissionService implements CommissionServiceInterface
{
    public function __construct(
        private readonly TenantContextInterface $context,
        private readonly OrderItemCommissionRepositoryInterface $commissions,
        private readonly CommissionRuleResolver $resolver,
        private readonly CommissionPreviewServiceInterface $previewService,
        private readonly CreateOrderItemCommissionAction $captureAction,
        private readonly ReverseCommissionAction $reverseAction,
        private readonly CreateCommissionAdjustmentAction $adjustmentAction,
        private readonly CommissionSettlementQuery $settlementQuery,
    ) {}

    public function resolveRate(
        int $tenantId,
        int $vendorId,
        ?int $productId = null,
        ?int $categoryId = null,
        ?int $currencyId = null,
        ?DateTimeInterface $asOf = null,
    ): ResolvedRate {
        return $this->resolver->resolve($tenantId, $vendorId, $productId, $categoryId, $currencyId, $asOf);
    }

    public function preview(int $tenantId, int $vendorId, array $input): array
    {
        return $this->previewService->preview($tenantId, $vendorId, $input);
    }

    public function captureForOrder(int $orderId): array
    {
        $tenantId = $this->context->id();
        $order = $this->commissions->findScopedOrder($orderId, $tenantId);
        if ($order === null) {
            abort_if($tenantId !== null, 404, __('commission::app.commissions.not-found'));

            return [];
        }

        $this->requireConfirmedOrder($order);

        return $this->captureAction->executeForOrder($order);
    }

    public function captureForOrderItem(int $orderItemId): ?OrderItemCommission
    {
        $item = $this->commissions->itemForCapture($orderItemId, $this->context->id());
        if ($item === null || $item->order === null || (int) $item->order->tenant_id !== (int) $item->tenant_id) {
            return null;
        }

        $this->requireConfirmedOrder($item->order);

        return $this->captureAction->execute($item);
    }

    private function requireConfirmedOrder(Order $order): void
    {
        $confirmed = match ($order->status) {
            OrderStatus::PENDING => false,
            OrderStatus::CANCELLED => $this->commissions->wasConfirmed($order),
            default => true,
        };

        if (! $confirmed || $order->isReplacement()) {
            throw new CommissionConfigurationException(__('commission::app.commissions.capture-ineligible'));
        }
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

    public function feeSummaries(Collection $commissions): array
    {
        return $this->settlementQuery->recordSummaries($commissions);
    }

    public function feeSummary(OrderItemCommission $commission): array
    {
        abort_unless($this->context->id() === null || $this->context->id() === (int) $commission->tenant_id, 404);

        return $this->settlementQuery->recordSummary($commission);
    }

    public function markSettled(int $tenantId, int $vendorId, int $currencyId, array $commissionIds): int
    {
        return $this->settlementQuery->markSettled($tenantId, $vendorId, $currencyId, $commissionIds);
    }

    public function hasFundedCaptureFailures(int $tenantId, int $vendorId, int $currencyId, string $from, string $to): bool
    {
        return $this->settlementQuery->hasFundedCaptureFailures($tenantId, $vendorId, $currencyId, $from, $to);
    }

    public function settlementSources(int $tenantId, int $vendorId, int $currencyId, string $from, string $to, bool $replayMissingReversals = false, ?SettlementSourceSelection $selection = null): array
    {
        return $this->settlementQuery->sources($tenantId, $vendorId, $currencyId, $from, $to, $replayMissingReversals, $selection);
    }
}
