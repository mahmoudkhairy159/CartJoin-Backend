<?php

declare(strict_types=1);

namespace Modules\Order\App\Services;

use Illuminate\Support\Facades\DB;
use Modules\Inventory\App\Contracts\InventoryServiceInterface;
use Modules\Order\App\Contracts\OrderAmendmentGuardInterface;
use Modules\Order\App\Contracts\OrderItemRepositoryInterface;
use Modules\Order\App\Contracts\OrderQuantityReductionRepositoryInterface;
use Modules\Order\App\Contracts\OrderQuantityReductionServiceInterface;
use Modules\Order\App\Contracts\OrderRepositoryInterface;
use Modules\Order\App\Enums\OrderQuantityReductionStatus;
use Modules\Order\App\Enums\PaymentStatus;
use Modules\Order\App\Jobs\ReconcileOrderQuantityReductions;
use Modules\Order\App\Models\Order;
use Modules\Order\App\Models\OrderQuantityReduction;
use Modules\Refund\App\Contracts\RefundServiceInterface;
use Modules\Refund\App\Enums\RefundStatus;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

final readonly class OrderQuantityReductionService implements OrderQuantityReductionServiceInterface
{
    public const REFUND_SOURCE = 'order_quantity_reduction';

    public function __construct(
        private OrderRepositoryInterface $orders,
        private OrderItemRepositoryInterface $items,
        private OrderQuantityReductionRepositoryInterface $reductions,
        private OrderAmendmentGuardInterface $guard,
        private RefundServiceInterface $refunds,
        private InventoryServiceInterface $inventory,
    ) {}

    public function history(int $tenantId, int $orderId): array
    {
        return DB::transaction(function () use ($tenantId, $orderId): array {
            $order = $this->orders->lockedForMutation($tenantId, $orderId);
            $editable = $this->hasSettledPayment($order);
            if ($editable) {
                try {
                    $this->guard->assertEditable($order);
                } catch (HttpExceptionInterface $error) {
                    if ($error->getStatusCode() !== 409) {
                        throw $error;
                    }
                    $editable = false;
                }
            }

            return [
                'revision' => $this->reductions->currentRevision($tenantId, $orderId),
                'editable' => $editable,
                'lines' => $this->items->forAmendment($order)->map(fn ($item): array => [
                    'order_item_id' => (int) $item->id,
                    'remaining' => max(0, (int) $item->quantity - (int) $item->refunded_qty),
                ])->all(),
                'receipts' => $this->reductions->history($tenantId, $orderId)->map(function (OrderQuantityReduction $receipt): OrderQuantityReduction {
                    return $receipt->setAttribute('can_abandon', $this->canAbandon($receipt));
                }),
            ];
        }, 3);
    }

    public function request(int $tenantId, int $orderId, int $actorId, array $command): OrderQuantityReduction
    {
        $lines = collect($command['lines'])->map(fn (array $line): array => [
            'order_item_id' => (int) $line['order_item_id'], 'quantity' => (int) $line['quantity'],
        ])->sortBy('order_item_id')->values()->all();
        $reason = trim($command['reason']);
        abort_if($reason === '', 422, __('order::amendments.reason-required'));
        $revision = (int) $command['expected_revision'];
        $fingerprint = hash('sha256', json_encode([$actorId, $revision, $reason, $lines], JSON_THROW_ON_ERROR));

        return DB::transaction(function () use ($tenantId, $orderId, $actorId, $command, $lines, $reason, $revision, $fingerprint): OrderQuantityReduction {
            $order = $this->orders->lockedForMutation($tenantId, $orderId);
            $existing = $this->reductions->byCommand($tenantId, $orderId, $command['command_id']);
            if ($existing !== null) {
                abort_unless(hash_equals($existing->fingerprint, $fingerprint), 409, __('order::amendments.command-conflict'));

                return $existing;
            }

            abort_unless($this->reductions->currentRevision($tenantId, $orderId) === $revision, 409, __('order::amendments.revision-conflict'));
            $this->assertEligible($order);

            $paid = $this->refunds->refundableBalanceForLines($order, $lines, lockForUpdate: true);
            $byItem = collect($paid['lines'])->keyBy(fn (array $line): int => (int) $line['order_item']->id);
            $remainingUnits = $this->items->forAmendment($order)->sum(fn ($line): int => max(0, (int) $line->quantity - (int) $line->refunded_qty));
            abort_if(collect($lines)->sum('quantity') >= $remainingUnits, 422, __('order::amendments.cancel-instead'));

            $snapshot = [];
            foreach ($lines as $line) {
                $basis = $byItem->get($line['order_item_id']);
                abort_unless($basis !== null && $basis['quantity'] === $line['quantity'] && $basis['order_item']->variant_id !== null,
                    422, __('order::amendments.quantity-unavailable'));
                $before = (int) $basis['order_item']->quantity - (int) $basis['order_item']->refunded_qty;
                $snapshot[] = [...$line,
                    'variant_id' => (int) $basis['order_item']->variant_id,
                    'quantity_before' => $before,
                    'quantity_after' => $before - $line['quantity'],
                    'amount' => $basis['balance'],
                ];
            }

            $this->refunds->preview($order, $lines, $paid['total_balance']);
            $receipt = $this->reductions->record($tenantId, $orderId, $actorId, [
                'command_id' => $command['command_id'], 'revision' => $revision + 1, 'reason' => $reason,
                'fingerprint' => $fingerprint, 'lines' => $snapshot, 'amount' => $paid['total_balance'],
                'status' => OrderQuantityReductionStatus::PENDING, 'retry_at' => now(),
            ]);
            ReconcileOrderQuantityReductions::dispatch($tenantId, (int) $receipt->id)->afterCommit();

            return $receipt;
        }, 3);
    }

    private function hasSettledPayment(Order $order): bool
    {
        return $order->settlement_completed_at !== null
            && in_array($order->payment_status, [PaymentStatus::PAID, PaymentStatus::PARTIAL_REFUND], true);
    }

    public function assertEligible(Order $order): void
    {
        $this->guard->assertEditable($order);
        abort_unless($this->hasSettledPayment($order), 409, __('order::amendments.payment-not-settled'));
    }

    public function abandon(int $tenantId, int $orderId, int $receiptId, int $actorId, array $command): OrderQuantityReduction
    {
        $reason = trim($command['reason']);
        abort_if($reason === '', 422, __('order::amendments.reason-required'));

        return DB::transaction(function () use ($tenantId, $orderId, $receiptId, $actorId, $command, $reason): OrderQuantityReduction {
            $this->orders->lockedForMutation($tenantId, $orderId);
            $receipt = $this->reductions->lockedReceipt($tenantId, $orderId, $receiptId);
            $revision = (int) $command['expected_revision'];
            if ($receipt->status === OrderQuantityReductionStatus::ABANDONED) {
                abort_unless($receipt->abandon_command_id === $command['command_id']
                    && (int) $receipt->abandoned_by_id === $actorId && $receipt->abandoned_reason === $reason
                    && $receipt->abandoned_revision === $revision + 1, 409, __('order::amendments.command-conflict'));

                return $receipt;
            }

            abort_unless($this->reductions->currentRevision($tenantId, $orderId) === $revision, 409, __('order::amendments.revision-conflict'));
            abort_if($this->reductions->usedAbandonCommand($tenantId, $orderId, $command['command_id']), 409, __('order::amendments.command-conflict'));
            abort_unless($this->canAbandon($receipt), 409, __('order::amendments.reduction-financial-attention'));

            $this->reductions->markAbandoned($receipt, $command['command_id'], $actorId, $revision + 1, $reason);

            return $receipt;
        }, 3);
    }

    private function canAbandon(OrderQuantityReduction $receipt): bool
    {
        return in_array($receipt->status, [OrderQuantityReductionStatus::PENDING, OrderQuantityReductionStatus::ATTENTION], true)
            && $this->refunds->permitsSourceAbandonment((int) $receipt->tenant_id, (int) $receipt->order_id, self::REFUND_SOURCE, (int) $receipt->id);
    }

    public function reconcile(int $tenantId, ?int $reductionId = null): void
    {
        foreach ($this->reductions->due($tenantId, $reductionId) as $receipt) {
            try {
                $this->reconcileOne($receipt);
            } catch (\Throwable $error) {
                $this->reductions->deferPending($receipt, now()->addMinutes(15));
                report($error);
            }
        }
    }

    public function canRecoverRefund(int $tenantId, int $orderId, int $reductionId): bool
    {
        return $this->reductions->hasOpen($tenantId, $orderId, $reductionId);
    }

    public function requestRefundRecheck(int $tenantId, int $orderId, int $reductionId): void
    {
        $this->reductions->requeueOpen($tenantId, $orderId, $reductionId);
    }

    private function reconcileOne(OrderQuantityReduction $receipt): void
    {
        $order = $this->orders->findScoped((int) $receipt->tenant_id, (int) $receipt->order_id);
        $actor = $this->orders->staffMember((int) $receipt->tenant_id, (int) $receipt->actor_id);
        $legs = collect($this->refunds->initiate(
            $order, $receipt->lines, $receipt->amount, $actor, 'gateway', $receipt->reason,
            'order-quantity-reduction:'.$receipt->id, self::REFUND_SOURCE, (int) $receipt->id,
        ));
        if ($legs->contains(fn ($leg): bool => $leg->status === RefundStatus::FAILED)) {
            $this->reductions->flagPending($receipt);

            return;
        }
        if ($legs->isEmpty() || $legs->contains(fn ($leg): bool => $leg->status !== RefundStatus::SUCCEEDED)) {
            $this->reductions->deferPending($receipt, now()->addMinutes(5));

            return;
        }

        DB::transaction(function () use ($order, $receipt): void {
            $order = $this->orders->lockedForMutation((int) $order->tenant_id, (int) $order->id);
            $locked = $this->reductions->lockedPending($receipt);
            if ($locked === null) {
                return;
            }

            foreach (collect($locked->lines)->groupBy('variant_id') as $variantId => $lines) {
                $this->restoreStock($order, (int) $variantId, (int) $lines->sum('quantity'), (int) $locked->id);
            }

            $this->reductions->markSettled($locked);
        }, 3);
    }

    private function restoreStock(Order $order, int $variantId, int $remaining, int $receiptId): void
    {
        $reservations = $this->orders->lockedReservations($order, $variantId);
        foreach ($reservations as $reservation) {
            if ($remaining === 0) {
                break;
            }
            $remaining -= $this->inventory->compensateConfirmedReservation($reservation, 'order-quantity-reduction:'.$receiptId, $remaining);
        }
        if ($remaining !== 0) {
            throw new \DomainException('Confirmed stock cannot be reconciled for this reduction.');
        }
    }
}
