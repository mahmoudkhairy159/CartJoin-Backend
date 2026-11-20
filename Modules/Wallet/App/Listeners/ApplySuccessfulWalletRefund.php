<?php

declare(strict_types=1);

namespace Modules\Wallet\App\Listeners;

use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Queue\InteractsWithQueue;
use Modules\Refund\App\Enums\RefundDestination;
use Modules\Refund\App\Events\RefundSucceeded;
use Modules\Wallet\App\Contracts\WalletRefundInterface;
use Modules\Wallet\App\DTOs\Refund\SuccessfulWalletRefundData;

/**
 * Queued after-commit listener for successful refunds (T089 / US3).
 *
 * Maps Refund's order/item facts to the Wallet refund DTO and delegates to
 * the producer-owned WalletRefundInterface. Idempotent and retry-safe.
 */
final class ApplySuccessfulWalletRefund implements ShouldQueue
{
    use InteractsWithQueue;

    public int $tries = 3;

    public bool $afterCommit = true;

    public function __construct(
        private readonly WalletRefundInterface $walletRefund,
    ) {}

    public function handle(RefundSucceeded $event): void
    {
        $refund = $event->refund;
        if ($refund->funding_rail !== null || $refund->status !== \Modules\Refund\App\Enums\RefundStatus::SUCCEEDED) {
            return;
        }
        $refund->loadMissing(['items.orderItem', 'order']);

        $order = $refund->order;
        if ($order === null || (int) $order->tenant_id !== (int) $refund->tenant_id || $order->user_id === null) {
            return;
        }

        $expectedWallet = bccomp((string) ($order->wallet_total ?? '0'), '0', 2) > 0;
        if (($expectedWallet || $refund->destination === RefundDestination::WALLET)
            && ((int) $refund->currency_id !== (int) $order->currency_id || $order->is_guest_checkout
                || $refund->items->contains(fn ($item) => (int) $item->orderItem?->order_id !== (int) $order->id
                    || (int) $item->orderItem?->tenant_id !== (int) $order->tenant_id))) {
            $this->walletRefund->recordSettlementFailure((int) $order->tenant_id, (int) $order->user_id, (int) $order->currency_id,
                (int) $order->id, (int) $refund->id, 'Historical refund ownership or currency does not match the purchase.');

            return;
        }

        // order_items.line_total is already the customer-paid, tax-inclusive
        // amount (see Refund\App\Services\RefundService) — do not add
        // tax_amount again when deriving the allocation denominator.
        // Attribute rounding by immutable settlement chronology. A later delivery may already have updated the order cache.
        $prior = \Illuminate\Support\Facades\DB::table('refund_items as ri')
            ->join('refunds as r', 'r.id', '=', 'ri.refund_id')
            ->where('r.tenant_id', $refund->tenant_id)->where('r.order_id', $refund->order_id)
            ->where('r.currency_id', $refund->currency_id)->where('r.status', \Modules\Refund\App\Enums\RefundStatus::SUCCEEDED->value)
            ->whereNull('r.funding_rail')->whereIn('ri.order_item_id', $refund->items->pluck('order_item_id'))
            ->where(function ($query) use ($refund): void {
                $settled = $refund->settled_at ?? $refund->created_at;
                $query->whereRaw('COALESCE(r.settled_at, r.created_at) < ?', [$settled])
                    ->orWhere(fn ($tie) => $tie->whereRaw('COALESCE(r.settled_at, r.created_at) = ?', [$settled])->where('r.id', '<', $refund->id));
            })->groupBy('ri.order_item_id')
            ->selectRaw('ri.order_item_id, SUM(ri.amount + ri.tax_amount) AS gross')->pluck('gross', 'order_item_id');
        $items = $refund->items->map(fn ($item) => [
            'refund_item_id' => (int) $item->id,
            'order_item_id' => (int) $item->order_item_id,
            'quantity' => (int) $item->quantity,
            'net_amount' => (string) $item->amount,
            'tax_amount' => (string) ($item->tax_amount ?? '0.00'),
            'original_line_amount' => (string) ($item->orderItem?->line_total ?? '0.00'),
            'prior_settled_gross' => (string) ($prior[$item->order_item_id] ?? '0.00'),
        ])->all();

        // Refund::$destination is cast to RefundDestination, so the old
        // `(int) $refund->destination` raised "Object of class
        // RefundDestination could not be converted to int" on every
        // successful wallet refund. Both shapes are accepted here.
        $destination = $refund->destination instanceof RefundDestination
            ? $refund->destination
            : RefundDestination::tryFrom((int) ($refund->destination ?? 1)) ?? RefundDestination::ORIGINAL_PAYMENT;

        $result = $this->walletRefund->applySuccessfulRefund(new SuccessfulWalletRefundData(
            tenantId: (int) $refund->tenant_id,
            userId: (int) $order->user_id,
            orderId: (int) $order->id,
            refundId: (int) $refund->id,
            currencyId: (int) $refund->currency_id,
            destination: $destination,
            successfulTotal: (string) $refund->amount,
            items: $items,
            correlationId: 'refund:'.(int) $refund->id,
            expectedWalletTender: $expectedWallet,
            shippingAmount: (string) ($refund->shipping_amount ?? '0.00'),
        ));
        if (count($result->ledgerEntryPublicIds) === 1 && $result->recoveryCasePublicIds === []) {
            $refund->newQuery()->where('tenant_id', $refund->tenant_id)->whereKey($refund->id)
                ->whereNull('wallet_ledger_public_id')->update(['wallet_ledger_public_id' => $result->ledgerEntryPublicIds[0]]);
        }
    }
}
