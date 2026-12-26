<?php

declare(strict_types=1);

namespace Modules\Loyalty\App\Services;

use App\Contracts\Tenancy\TenantContextInterface;
use App\Enums\Tenancy\Origin;
use App\Enums\Tenancy\Surface;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Modules\Loyalty\App\Contracts\LoyaltyAllocationInterface;
use Modules\Loyalty\App\Contracts\LoyaltyEarningInterface;
use Modules\Loyalty\App\Contracts\LoyaltyRefundInterface;
use Modules\Loyalty\App\Contracts\OrderRewardReconciliationInterface;
use Modules\Loyalty\App\Contracts\OrderRewardRepositoryInterface;
use Modules\Loyalty\App\DTOs\DeliveredOrderData;
use Modules\Loyalty\App\DTOs\DeliveredOrderItemData;
use Modules\Loyalty\App\DTOs\RefundItemData;
use Modules\Loyalty\App\DTOs\SuccessfulRefundData;
use Modules\Loyalty\App\Exceptions\LoyaltyIneligibleException;
use Modules\Loyalty\App\Exceptions\LoyaltyStateConflictException;
use Modules\Loyalty\App\Jobs\ReconcileOrderRewards;
use Modules\Loyalty\App\Models\LoyaltyOrderReconciliation;
use Modules\Loyalty\App\Support\Money;
use Modules\Order\App\Contracts\PaidOrderItemBasisInterface;
use Modules\Order\App\Enums\OrderStatus;
use Modules\Order\App\Enums\PaymentStatus;
use Modules\Order\App\Models\Order;

final class OrderRewardReconciliationService implements OrderRewardReconciliationInterface
{
    public function __construct(private OrderRewardRepositoryInterface $repository, private TenantContextInterface $context,
        private LoyaltyEarningInterface $earning, private LoyaltyAllocationInterface $allocations, private LoyaltyRefundInterface $refunds,
        private LoyaltyRedemptionAllocationService $allocationMath, private LoyaltyAuditService $audit,
        private PaidOrderItemBasisInterface $paidBasis) {}

    public function request(int $tenantId, int $orderId, bool $testDelivery = false): void
    {
        $this->scoped($tenantId, $orderId, function () use ($tenantId, $orderId, $testDelivery): void {
            DB::transaction(function () use ($tenantId, $orderId, $testDelivery): void {
                $order = $this->repository->lockOrder($tenantId, $orderId);
                if ($order->isReplacement() || $order->is_gift_card_purchase) {
                    return;
                }
                $work = $this->repository->work($tenantId, $orderId);
                $test = $testDelivery || (bool) $work?->test_delivery_seen;
                $facts = $this->repository->facts($order, $this->repository->refunds($order), $test);
                $test = (bool) $facts['test'];
                if ($work === null) {
                    $work = $this->repository->createWork(['tenant_id' => $tenantId, 'order_id' => $orderId,
                        'test_delivery_seen' => $test, 'source_hash' => $facts['hash'], 'available_at' => now()]);
                } elseif ($work->source_hash !== $facts['hash'] || ($test && ! $work->test_delivery_seen)) {
                    $this->repository->updateWork($work, ['test_delivery_seen' => $test, 'source_hash' => $facts['hash'], 'attempts' => 0,
                        'available_at' => now(), 'completed_at' => null, 'last_error_class' => null]);
                }
                if ($work->processed_hash === $facts['hash'] || $work->attempts >= 5 || $work->available_at->isFuture()) {
                    return;
                }
                DB::afterCommit(function () use ($tenantId, $orderId): void {
                    try {
                        ReconcileOrderRewards::dispatch($tenantId, $orderId);
                    } catch (\Throwable $error) {
                        Log::warning('Order reward work retained after enqueue failure.', ['error_class' => $error::class]);
                    }
                });
            });
        });
    }

    public function attention(int $tenantId): array
    {
        if (! $this->context->check() || $this->context->id() !== $tenantId) {
            throw (new ModelNotFoundException)->setModel(LoyaltyOrderReconciliation::class);
        }

        return $this->repository->attention($tenantId)->map(fn ($work) => [
            'order_id' => (int) $work->order_id, 'attempts' => (int) $work->attempts,
            'needs_attention' => $work->attempts >= 5, 'next_retry_at' => $work->attempts < 5 ? $work->available_at->toIso8601String() : null,
            'updated_at' => $work->updated_at->toIso8601String(),
        ])->all();
    }

    public function retry(int $tenantId, int $orderId, int $actorId, string $reason): void
    {
        $this->scoped($tenantId, $orderId, function () use ($tenantId, $orderId, $actorId, $reason): void {
            DB::transaction(function () use ($tenantId, $orderId, $actorId, $reason): void {
                $order = $this->repository->lockOrder($tenantId, $orderId);
                $work = $this->repository->work($tenantId, $orderId);
                if ($work === null) {
                    throw (new ModelNotFoundException)->setModel(LoyaltyOrderReconciliation::class);
                }
                if ($work->attempts < 1 || $work->last_error_class === null || $work->source_hash === $work->processed_hash) {
                    throw new LoyaltyStateConflictException('There is no failed reward work to retry.');
                }
                $this->audit->record($tenantId, 'order-rewards.retry', 'order', (string) $orderId,
                    actorGuard: 'tenant-api', actorType: 'tenant_admin', actorId: $actorId, reason: $reason,
                    before: ['attempts' => $work->attempts], after: ['attempts' => 0]);
                $this->repository->updateWork($work, ['attempts' => 0, 'available_at' => now(), 'last_error_class' => null]);
                $this->request($tenantId, (int) $order->id);
            });
        });
    }

    public function reconcile(int $tenantId, int $orderId): void
    {
        $this->scoped($tenantId, $orderId, function () use ($tenantId, $orderId): void {
            try {
                DB::transaction(function () use ($tenantId, $orderId): void {
                    $order = $this->repository->lockOrder($tenantId, $orderId);
                    $work = $this->repository->work($tenantId, $orderId);
                    if ($work === null) {
                        return;
                    }
                    $refunds = $this->repository->refunds($order);
                    $facts = $this->repository->facts($order, $refunds, (bool) $work->test_delivery_seen);
                    if ($facts['test'] && ! $work->test_delivery_seen) {
                        $this->repository->updateWork($work, ['test_delivery_seen' => true]);
                    }
                    if ($work->source_hash !== $facts['hash']) {
                        $this->repository->updateWork($work, ['source_hash' => $facts['hash'], 'attempts' => 0, 'available_at' => now(), 'completed_at' => null]);
                    }
                    if ($work->processed_hash === $facts['hash'] || $work->attempts >= 5 || $work->available_at->isFuture()) {
                        return;
                    }
                    $fullyRefunded = $order->payment_status === PaymentStatus::REFUNDED;
                    $refunded = '0.00';
                    foreach ($refunds as $refund) {
                        $refunded = bcadd($refunded, (string) $refund->amount, 2);
                    }
                    $fullyRefunded = $fullyRefunded || (bccomp((string) $order->grand_total, '0.00', 2) > 0
                        && bccomp($refunded, (string) $order->grand_total, 2) >= 0);
                    $loyaltyReturned = $facts['loyalty_returned_units'] ?? [];
                    $allUnitsRefunded = $order->items->isNotEmpty() && $order->items->every(function ($item) use ($refunds, $loyaltyReturned): bool {
                        return $refunds->flatMap(fn ($r) => $r->items)->where('order_item_id', $item->id)->sum('quantity')
                            + ($loyaltyReturned[$item->id] ?? 0) >= (int) $item->quantity;
                    });
                    $fullyRefunded = $fullyRefunded || $allUnitsRefunded;
                    $financiallyReady = in_array($order->payment_status, [PaymentStatus::PAID, PaymentStatus::PARTIAL_REFUND], true)
                        && $order->settlement_completed_at !== null && $order->settlement_review_at === null;
                    if ($work->earning_completed_at === null && $financiallyReady && $facts['delivered']) {
                        if (! $facts['test'] && ! $fullyRefunded && ! $order->is_guest_checkout && $order->user !== null
                            && ! $order->user->is_guest && ! $order->user->blocked && $order->user->is_active && $order->user->deleted_by_user_at === null
                            && ! in_array($order->status, [OrderStatus::CANCELLED, OrderStatus::REFUNDED], true)) {
                            try {
                                $this->earning->awardDeliveredItems($this->earningData($order, $facts['qualified_at'] ?? null));
                            } catch (LoyaltyIneligibleException) {
                                // A successful no-program decision is retained; later configuration must not retroactively award it.
                            }
                        }
                        $this->repository->updateWork($work, ['earning_completed_at' => now()]);
                    }
                    foreach ($refunds as $refund) {
                        $items = [];
                        foreach ($refund->items as $item) {
                            $original = $order->items->firstWhere('id', $item->order_item_id);
                            if ($original === null || (int) $refund->currency_id !== (int) $order->currency_id) {
                                throw new \DomainException('Refund reward evidence does not belong to the purchase.');
                            }
                            $items[] = new RefundItemData((int) $item->id, (int) $item->order_item_id,
                                (int) $item->quantity, (int) $original->quantity, (string) $item->amount, (string) $item->tax_amount);
                        }
                        $this->refunds->applySuccessfulRefund(new SuccessfulRefundData($tenantId, $orderId,
                            (int) $refund->id, (int) $order->currency_id, $items, (string) $refund->amount, 'refund:'.$refund->id, $fullyRefunded, restoreOnly: true));
                    }
                    if ($order->status === OrderStatus::CANCELLED) {
                        $items = $order->items->map(fn ($item) => new RefundItemData(null, (int) $item->id,
                            (int) $item->quantity, (int) $item->quantity, '0.00'))->all();
                        $this->refunds->applySuccessfulRefund(new SuccessfulRefundData($tenantId, $orderId,
                            null, (int) $order->currency_id, $items, '0.00', 'cancelled-order:'.$orderId, restoreOnly: true));
                    }
                    if ($refunds->isNotEmpty() || $loyaltyReturned !== []) {
                        $cumulative = $this->cumulativeRefunds($order, $refunds, $fullyRefunded, $loyaltyReturned);
                        $netItems = $order->items->map(fn ($i) => new RefundItemData(null, (int) $i->id,
                            (int) $cumulative[$i->id]['refunded_quantity'], (int) $i->quantity,
                            Money::fromMinor((int) $cumulative[$i->id]['amount_minor'])))->all();
                        $this->refunds->applySuccessfulRefund(new SuccessfulRefundData($tenantId, $orderId,
                            $refunds->isEmpty() ? null : (int) $refunds->last()->id, (int) $order->currency_id, $netItems, $refunded,
                            'refund-net:order:'.$orderId.':'.$facts['hash'], $fullyRefunded, cumulativeItems: $cumulative));
                    }
                    $this->repository->updateWork($work, ['processed_hash' => $facts['hash'], 'completed_at' => now(), 'last_error_class' => null]);
                });
            } catch (\Throwable $error) {
                DB::transaction(function () use ($tenantId, $orderId, $error): void {
                    $this->repository->lockOrder($tenantId, $orderId);
                    $work = $this->repository->work($tenantId, $orderId);
                    if ($work !== null && $work->source_hash !== $work->processed_hash) {
                        $attempts = $work->attempts + 1;
                        $this->repository->updateWork($work, ['attempts' => $attempts, 'available_at' => now()->addMinutes(min(60, 2 ** $attempts)),
                            'last_error_class' => substr($error::class, 0, 180)]);
                    }
                });
                Log::warning('Order rewards require retry or attention.', ['error_class' => $error::class]);
            }
        });
    }

    private function earningData(Order $order, ?string $qualifiedAt): DeliveredOrderData
    {
        $basis = $this->paidBasis->forOrder((int) $order->tenant_id, (int) $order->id);
        $basisItems = collect($basis->items)->keyBy('orderItemId');
        $allocated = collect($this->allocations->forOrder((int) $order->tenant_id, (int) $order->id))->keyBy('order_item_id');
        $weights = $order->items->map(fn ($i) => ['order_item_id' => (int) $i->id,
            'vendor_id' => $i->vendor_id, 'line_total' => (string) $i->line_total, 'quantity' => (int) $i->quantity])->all();
        $paid = bcsub((string) $order->grand_total, (string) $order->shipping_total, 2);
        $paid = bccomp($paid, '0.00', 2) > 0 ? $paid : '0.00';
        $paidLines = collect($this->allocationMath->distributeAcrossItems($paid, 0, $weights))->keyBy('order_item_id');
        $couponLines = collect($this->allocationMath->distributeAcrossItems((string) $order->coupon_discount, 0, $weights))->keyBy('order_item_id');
        $items = $order->items->map(function ($item) use ($basis, $basisItems, $allocated, $paidLines, $couponLines) {
            $line = $basisItems->get((int) $item->id);
            if ($line === null) {
                throw new \DomainException('Missing paid purchase line.');
            }
            $canonical = $basis->hasExactPaidAmounts();

            $catalog = $item->loyalty_catalog_snapshot;
            $categoryIds = $catalog === null ? ($item->product?->categories?->modelKeys() ?? []) : ($catalog['category_ids'] ?? []);
            $brandId = $catalog === null ? $item->product?->brand_id : ($catalog['brand_id'] ?? null);

            return new DeliveredOrderItemData((int) $item->id,
                $item->product_id === null ? null : (int) $item->product_id, null, $brandId === null ? null : (int) $brandId, $item->vendor_id === null ? null : (int) $item->vendor_id, (int) $item->quantity,
                (string) $item->unit_price, $canonical ? $line->lineGross : (string) $item->line_total,
                $line->taxAmount, $line->lineDiscount,
                $canonical ? $line->loyaltyDiscount : Money::fromMinor((int) ($allocated->get((int) $item->id)['value_minor'] ?? 0)),
                paidLineTotal: $canonical ? $line->paidGross : Money::fromMinor((int) ($paidLines->get((int) $item->id)['value_minor'] ?? 0)),
                orderDiscountAmount: $canonical ? $line->couponDiscount : Money::fromMinor((int) ($couponLines->get((int) $item->id)['value_minor'] ?? 0)),
                categoryIds: array_map('intval', $categoryIds));
        })->all();

        return new DeliveredOrderData((int) $order->tenant_id, (int) $order->id, (int) $order->user_id,
            (int) $order->currency_id, $items, sourceEventKey: 'order-delivered:'.$order->id, qualifiedAt: $qualifiedAt);
    }

    private function cumulativeRefunds(Order $order, Collection $refunds, bool $full, array $loyaltyReturned): array
    {
        $redemptions = collect($this->allocations->forOrder((int) $order->tenant_id, (int) $order->id))->keyBy('order_item_id');
        $summary = [];
        foreach ($order->items as $item) {
            $lines = $refunds->flatMap(fn ($r) => $r->items)->where('order_item_id', $item->id);
            $amount = '0.00';
            foreach ($lines as $line) {
                $amount = bcadd($amount, bcadd((string) $line->amount, (string) $line->tax_amount, 2), 2);
            }
            // Refund owns allocation of quantities across payment rails. Its actual
            // persisted leg quantities partition returned units; each monetary leg is net amount plus tax.
            $quantity = (int) $lines->sum('quantity') + ($loyaltyReturned[$item->id] ?? 0);
            if ($quantity > (int) $item->quantity) {
                throw new \DomainException('Settled refund units exceed purchased units.');
            }
            $summary[$item->id] = ['amount_minor' => Money::toMinor($amount), 'refunded_quantity' => $quantity,
                'original_quantity' => (int) $item->quantity, 'original_line_total_minor' => Money::toMinor((string) $item->line_total),
                'restored_loyalty_minor' => (int) ($redemptions->get((int) $item->id)['restored_value_minor'] ?? 0),
                'fully_refunded' => $full, 'refund_ids' => $refunds->pluck('id')->map(fn ($id) => (int) $id)->all()];
        }

        return $summary;
    }

    private function scoped(int $tenantId, int $orderId, callable $work): void
    {
        if ($this->context->check()) {
            if ($this->context->id() !== $tenantId) {
                throw (new ModelNotFoundException)->setModel(LoyaltyOrderReconciliation::class);
            }
            $work();

            return;
        }
        $this->context->run($this->repository->tenantForOrder($tenantId, $orderId), Surface::BACKGROUND_WORK, Origin::UNIT_OF_WORK, $work);
    }
}
