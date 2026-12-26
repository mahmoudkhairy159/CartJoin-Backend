<?php

declare(strict_types=1);

namespace Modules\Order\App\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Database\Eloquent\Builder;
use Modules\Inventory\App\Contracts\InventoryServiceInterface;
use Modules\Inventory\App\Enums\InventoryReservationStatus;
use Modules\Inventory\App\Models\InventoryReservation;
use Modules\Order\App\Contracts\OrderAmendmentGuardInterface;
use Modules\Order\App\Contracts\OrderQuantityReductionServiceInterface;
use Modules\Order\App\Contracts\OrderRepositoryInterface;
use Modules\Order\App\Enums\OrderQuantityReductionStatus;
use Modules\Order\App\Enums\PaymentStatus;
use Modules\Order\App\Jobs\ReconcileOrderQuantityReductions;
use Modules\Order\App\Models\Order;
use Modules\Order\App\Models\OrderQuantityReduction;
use Modules\Order\App\Repositories\OrderQuantityReductionRepository;
use Modules\Refund\App\Contracts\RefundServiceInterface;
use Modules\Refund\App\Enums\RefundStatus;
use Modules\TenantAdmin\App\Models\TenantAdmin;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

final readonly class OrderQuantityReductionService implements OrderQuantityReductionServiceInterface
{
    public const REFUND_SOURCE = 'order_quantity_reduction';

    public function __construct(
        private OrderRepositoryInterface $orders,
        private OrderQuantityReductionRepository $reductions,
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

            $query = $this->reductions->forOrder($tenantId, $orderId);

            return [
                'revision' => $this->reductions->currentRevision($query),
                'editable' => $editable,
                'lines' => $order->items()->orderBy('id')->get()->map(fn ($item): array => [
                    'order_item_id' => (int) $item->id,
                    'remaining' => max(0, (int) $item->quantity - (int) $item->refunded_qty),
                ])->all(),
                'receipts' => $query->orderByDesc('revision')->limit(50)->get()->map(function (OrderQuantityReduction $receipt): OrderQuantityReduction {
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
            $history = $this->reductions->forOrder($tenantId, $orderId);
            $existing = (clone $history)->where('command_id', $command['command_id'])->first();
            if ($existing !== null) {
                abort_unless(hash_equals($existing->fingerprint, $fingerprint), 409, __('order::amendments.command-conflict'));

                return $existing;
            }

            abort_unless($this->reductions->currentRevision($history) === $revision, 409, __('order::amendments.revision-conflict'));
            $this->assertEligible($order);

            $paid = $this->refunds->refundableBalanceForLines($order, $lines, lockForUpdate: true);
            $byItem = collect($paid['lines'])->keyBy(fn (array $line): int => (int) $line['order_item']->id);
            $remainingUnits = $order->items()->get()->sum(fn ($line): int => max(0, (int) $line->quantity - (int) $line->refunded_qty));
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
            $receipt = OrderQuantityReduction::query()->create([
                'tenant_id' => $tenantId, 'order_id' => $orderId, 'actor_id' => $actorId,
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
            $history = $this->reductions->forOrder($tenantId, $orderId);
            $receipt = (clone $history)->lockForUpdate()->findOrFail($receiptId);
            $revision = (int) $command['expected_revision'];
            if ($receipt->status === OrderQuantityReductionStatus::ABANDONED) {
                abort_unless($receipt->abandon_command_id === $command['command_id']
                    && (int) $receipt->abandoned_by_id === $actorId && $receipt->abandoned_reason === $reason
                    && $receipt->abandoned_revision === $revision + 1, 409, __('order::amendments.command-conflict'));

                return $receipt;
            }

            abort_unless($this->reductions->currentRevision($history) === $revision, 409, __('order::amendments.revision-conflict'));
            abort_if((clone $history)->where('abandon_command_id', $command['command_id'])->exists(), 409, __('order::amendments.command-conflict'));
            abort_unless($this->canAbandon($receipt), 409, __('order::amendments.reduction-financial-attention'));

            $receipt->update([
                'status' => OrderQuantityReductionStatus::ABANDONED, 'retry_at' => null,
                'abandon_command_id' => $command['command_id'], 'abandoned_by_id' => $actorId,
                'abandoned_revision' => $revision + 1, 'abandoned_reason' => $reason, 'abandoned_at' => now(),
            ]);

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
        OrderQuantityReduction::query()->where('tenant_id', $tenantId)
            ->where('status', OrderQuantityReductionStatus::PENDING->value)
            ->where('retry_at', '<=', now())->when($reductionId !== null, fn ($query) => $query->whereKey($reductionId))
            ->orderBy('retry_at')->orderBy('id')->limit(50)->get()->each(function (OrderQuantityReduction $receipt): void {
                try {
                    $this->reconcileOne($receipt);
                } catch (\Throwable $error) {
                    $this->pending($receipt)->update(['retry_at' => now()->addMinutes(15)]);
                    report($error);
                }
            });
    }

    public function canRecoverRefund(int $tenantId, int $orderId, int $reductionId): bool
    {
        return $this->recoverableRefundSource($tenantId, $orderId, $reductionId)->exists();
    }

    public function requestRefundRecheck(int $tenantId, int $orderId, int $reductionId): void
    {
        $this->recoverableRefundSource($tenantId, $orderId, $reductionId)->update([
            'status' => OrderQuantityReductionStatus::PENDING->value,
            'retry_at' => now(),
        ]);
    }

    private function recoverableRefundSource(int $tenantId, int $orderId, int $reductionId): Builder
    {
        return $this->reductions->forOrder($tenantId, $orderId)->whereKey($reductionId)->whereIn('status', [
            OrderQuantityReductionStatus::PENDING->value,
            OrderQuantityReductionStatus::ATTENTION->value,
        ]);
    }

    private function reconcileOne(OrderQuantityReduction $receipt): void
    {
        $order = Order::query()->where('tenant_id', $receipt->tenant_id)->findOrFail($receipt->order_id);
        $actor = TenantAdmin::query()->where('tenant_id', $receipt->tenant_id)->find($receipt->actor_id);
        $legs = collect($this->refunds->initiate(
            $order, $receipt->lines, $receipt->amount, $actor, 'gateway', $receipt->reason,
            'order-quantity-reduction:'.$receipt->id, self::REFUND_SOURCE, (int) $receipt->id,
        ));
        if ($legs->contains(fn ($leg): bool => $leg->status === RefundStatus::FAILED)) {
            $this->pending($receipt)->update(['status' => OrderQuantityReductionStatus::ATTENTION->value, 'retry_at' => null]);

            return;
        }
        if ($legs->isEmpty() || $legs->contains(fn ($leg): bool => $leg->status !== RefundStatus::SUCCEEDED)) {
            $this->pending($receipt)->update(['retry_at' => now()->addMinutes(5)]);

            return;
        }

        DB::transaction(function () use ($order, $receipt): void {
            $order = $this->orders->lockedForMutation((int) $order->tenant_id, (int) $order->id);
            $locked = $this->pending($receipt)->lockForUpdate()->first();
            if ($locked === null) {
                return;
            }

            foreach (collect($locked->lines)->groupBy('variant_id') as $variantId => $lines) {
                $this->restoreStock($order, (int) $variantId, (int) $lines->sum('quantity'), (int) $locked->id);
            }

            $locked->update(['status' => OrderQuantityReductionStatus::SETTLED, 'settled_at' => now(), 'retry_at' => null]);
        }, 3);
    }

    private function pending(OrderQuantityReduction $receipt): Builder
    {
        return $this->reductions->forOrder((int) $receipt->tenant_id, (int) $receipt->order_id)
            ->whereKey($receipt->id)->where('status', OrderQuantityReductionStatus::PENDING->value);
    }

    private function restoreStock(Order $order, int $variantId, int $remaining, int $receiptId): void
    {
        $reservations = InventoryReservation::query()->where('tenant_id', $order->tenant_id)
            ->where('variant_id', $variantId)->where('referenceable_type', $order->getMorphClass())
            ->where('referenceable_id', $order->id)->where('status', InventoryReservationStatus::CONFIRMED->value)
            ->orderBy('id')->lockForUpdate()->get();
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
