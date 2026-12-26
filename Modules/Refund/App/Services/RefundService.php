<?php

declare(strict_types=1);

namespace Modules\Refund\App\Services;

use Illuminate\Contracts\Container\BindingResolutionException;
use Illuminate\Contracts\Container\Container;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\QueryException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Modules\Core\App\Support\MoneyMath;
use Modules\GiftCard\App\Contracts\GiftCardPurchaseInterface;
use Modules\GiftCard\App\Contracts\GiftCardServiceInterface;
use Modules\GiftCard\App\Exceptions\GiftCardRefundSettlementException;
use Modules\GiftCard\App\Models\OrderGiftCardRedemption;
use Modules\Order\App\Contracts\OrderAmendmentGuardInterface;
use Modules\Order\App\Contracts\OrderQuantityReductionServiceInterface;
use Modules\Order\App\Contracts\PaidOrderItemBasisInterface;
use Modules\Order\App\Enums\OrderStatus;
use Modules\Order\App\Enums\PaymentStatusCode;
use Modules\Order\App\Models\Order;
use Modules\Order\App\Models\OrderItem;
use Modules\OrderReturn\App\Contracts\ReturnServiceInterface;
use Modules\Payment\App\DTOs\RefundResult;
use Modules\Payment\App\Enums\GatewayKind;
use Modules\Payment\App\Enums\PaymentGatewayProviderCode;
use Modules\Payment\App\Models\Payment;
use Modules\Payment\App\Models\PaymentGateway;
use Modules\Payment\App\Reconciliation\CaseCheckResult;
use Modules\Payment\App\Reconciliation\CaseLedger;
use Modules\Payment\App\Reconciliation\ProviderBinding;
use Modules\Payment\App\Reconciliation\ReconciliationCase;
use Modules\Refund\App\Contracts\RefundRepositoryInterface;
use Modules\Refund\App\Contracts\RefundServiceInterface;
use Modules\Refund\App\Enums\RefundDestination;
use Modules\Refund\App\Enums\RefundFundingRail;
use Modules\Refund\App\Enums\RefundStatus;
use Modules\Refund\App\Events\RefundSucceeded;
use Modules\Refund\App\Exceptions\InvalidRefundLineException;
use Modules\Refund\App\Exceptions\InvalidRefundTransitionException;
use Modules\Refund\App\Exceptions\RefundAmountExceededException;
use Modules\Refund\App\Exceptions\RefundCeilingViolationException;
use Modules\Refund\App\Jobs\ReconcileRefundWork;
use Modules\Refund\App\Models\Refund;
use Modules\Refund\App\Models\RefundCommand;
use Modules\Refund\App\Models\RefundEvent;
use Modules\Refund\App\Models\RefundItem;
use Modules\Refund\App\Models\RefundStatusHistory;
use Modules\Wallet\App\Contracts\WalletRefundInterface;
use Modules\Wallet\App\Enums\OrderWalletPaymentStatus;
use Modules\Wallet\App\Exceptions\WalletException;
use Modules\Wallet\App\Repositories\OrderWalletPaymentRepository;
use Throwable;

class RefundService implements RefundServiceInterface
{
    public function __construct(
        protected readonly RefundRepositoryInterface $refundRepository,
        protected readonly Container $container,
    ) {}

    // ------------------------------------------------------------------
    public function blocksWalletSettlement(int $tenantId, int $orderId): bool
    {
        return $this->refundRepository->hasHeadroomReservingForOrder($tenantId, $orderId);
    }

    // Allocation engine (REQ-052-006, REQ-052-007, REQ-052-008)
    // ------------------------------------------------------------------

    /**
     * Step 1 of the allocation pipeline: resolve each requested line to its
     * remaining refundable balance and its own tax ratio.
     *
     * Paid money comes from Order's versioned port. Null/1 preserves the
     * legacy human-approved tax-inclusive line_total contract. Versions 2 and
     * 3 use frozen checkout amounts. Wallet and gift cards remain paid tenders.
     * order_items.tax_amount remains PER-UNIT. Explicit quantity 0 is a
     * monetary-only adjustment and must never imply a physical return.
     *
     * A requested `quantity` is a real cap, not decoration: refunding N units
     * of a line can never release more than N units' worth of value, and can
     * never push order_items.refunded_qty past the line's own quantity. The
     * balance is therefore min(money still owed, requested units × unit gross).
     *
     * @param  list<array{order_item_id:int, quantity?:int}>  $lines
     * @return array{lines: list<array{order_item: OrderItem, balance: string, quantity: int, unit_gross: string, tax_ratio: string}>, total_balance: string}
     */
    public function refundableBalanceForLines(Order $order, array $lines, bool $lockForUpdate = false): array
    {
        return $this->lineBalances($order, $lines, $lockForUpdate);
    }

    private function lineBalances(Order $order, array $lines, bool $lockForUpdate, ?int $excludingCommandId = null): array
    {
        $lines = $this->mergeDuplicateLines($lines);
        $paidBasis = $this->container->make(PaidOrderItemBasisInterface::class)
            ->forOrder((int) $order->tenant_id, (int) $order->id);
        $paidItems = collect($paidBasis->items)->keyBy('orderItemId');

        $orderItemIds = array_map(static fn (array $line): int => (int) $line['order_item_id'], $lines);

        $query = OrderItem::where('order_id', $order->id)
            ->where('tenant_id', $order->tenant_id)
            ->whereIn('id', $orderItemIds);

        if ($lockForUpdate) {
            $query->lockForUpdate();
        }

        $orderItems = $query->get()->keyBy('id');
        $reservedLines = RefundItem::query()->whereIn('order_item_id', $orderItemIds)
            ->whereHas('refund', fn (Builder $refund) => $refund->where('tenant_id', $order->tenant_id)
                ->where('order_id', $order->id)->holdsHeadroom()
                ->when($excludingCommandId !== null, fn ($query) => $query->where(fn ($scope) => $scope
                    ->whereNull('refund_command_id')->orWhere('refund_command_id', '!=', $excludingCommandId))))
            ->selectRaw('order_item_id, SUM(amount + tax_amount) AS gross, SUM(tax_amount) AS tax, SUM(quantity) AS qty')
            ->groupBy('order_item_id')->get()->keyBy('order_item_id');

        // Every requested line must resolve to this tenant-scoped order, or
        // the whole command fails closed (BUG-005) — a foreign/missing ID
        // must never be silently dropped and have its amount redistributed
        // onto the remaining valid lines. The message stays generic to
        // preserve tenant/order non-enumeration.
        foreach ($orderItemIds as $orderItemId) {
            if (! $orderItems->has($orderItemId)) {
                throw new InvalidRefundLineException;
            }
        }

        $result = [];
        $totalBalance = '0.00';

        foreach ($lines as $line) {
            $orderItem = $orderItems->get((int) $line['order_item_id']);
            $itemBasis = $paidItems->get((int) $orderItem->id) ?? throw new InvalidRefundLineException;
            $paidGross = $itemBasis->paidGross;
            $reserved = $reservedLines->get($orderItem->id);
            $priorGross = (string) ($reserved?->gross ?? ($excludingCommandId === null ? $orderItem->refunded_amount : '0.00') ?? '0.00');
            $priorTax = (string) ($reserved?->tax ?? '0.00');
            $monetaryOnly = array_key_exists('quantity', $line) && (int) $line['quantity'] === 0;
            $balance = bcsub($paidGross, $priorGross, 2);

            if (bccomp($balance, '0', 2) <= 0) {
                continue;
            }

            $lineQuantity = (int) $orderItem->quantity;
            $remainingQty = $lineQuantity - (int) ($reserved?->qty ?? ($excludingCommandId === null ? $orderItem->refunded_qty : 0));

            // The line still owes money but every unit is already accounted
            // for — nothing further can be released against it.
            if ($lineQuantity <= 0 || (! $monetaryOnly && $remainingQty <= 0)) {
                continue;
            }

            // Legacy (non-exact) paid basis derives the unit gross by division.
            // Compute past the target scale, then round HALF UP — bcmath's
            // truncation at 4dp stranded the last cent (100.00 across 3 units
            // offered only 99.99 of refundable cap for all 3 units).
            $unitGross = MoneyMath::roundHalfUp(bcdiv($paidGross, (string) $lineQuantity, 10), 4);

            $requestedQty = isset($line['quantity']) ? (int) $line['quantity'] : $remainingQty;
            $requestedQty = $monetaryOnly ? 0 : max(1, min($requestedQty, $remainingQty));

            // Cap the released value at the requested units' worth. Asking for
            // 1 of 5 units must not unlock the whole line. Rounding half up
            // lets units × unit_gross land back on the line's own paid gross
            // instead of a cent short of it.
            $quantityCap = $monetaryOnly || ($paidBasis->hasExactPaidAmounts() && $requestedQty === $remainingQty)
                ? $balance : MoneyMath::roundHalfUp(bcmul($unitGross, (string) $requestedQty, 6), 2);

            if (bccomp($quantityCap, $balance, 2) < 0) {
                $balance = $quantityCap;
            }

            if (bccomp($balance, '0', 2) <= 0) {
                continue;
            }

            $lineTax = $paidBasis->hasExactPaidAmounts()
                ? $itemBasis->taxAmount
                : bcmul((string) $orderItem->tax_amount, (string) $lineQuantity, 4);
            if ($paidBasis->hasExactPaidAmounts() && bccomp($lineTax, $paidGross, 2) > 0) {
                $lineTax = $paidGross;
            }
            // The legacy-basis tax ratio rounds HALF UP as well: a truncated
            // ratio understated every derived tax split (M6).
            $taxRatio = bccomp($paidGross, '0', 2) === 0
                ? '0'
                : MoneyMath::roundHalfUp(bcdiv($lineTax, $paidGross, 10), 4);

            $result[] = [
                'order_item' => $orderItem,
                'balance' => $balance,
                'quantity' => $requestedQty,
                'unit_gross' => $unitGross,
                'tax_ratio' => $taxRatio,
                'monetary_only' => $monetaryOnly,
                'paid_tax_numerator' => $paidBasis->hasExactPaidAmounts() ? $lineTax : null,
                'paid_tax_denominator' => $paidBasis->hasExactPaidAmounts() ? $paidGross : null,
                'paid_gross' => $paidGross,
                'prior_gross' => $priorGross,
                'prior_tax' => $priorTax,
            ];

            $totalBalance = bcadd($totalBalance, $balance, 2);
        }

        return ['lines' => $result, 'total_balance' => $totalBalance];
    }

    public function verifyStandaloneReturnCredit(Order $order, int $refundId, array $lines): array
    {
        $legs = $this->refundRepository->standaloneRefundLegs((int) $order->tenant_id, (int) $order->id, $refundId);
        $first = $legs->first();
        $invalid = fn () => new InvalidRefundTransitionException(__('orderreturn::operations.refund-credit-mismatch'));
        if (! $first || $lines === []) {
            throw $invalid();
        }

        $credited = [];
        foreach ($legs as $leg) {
            if ($leg->status !== RefundStatus::SUCCEEDED || $leg->destination !== $first->destination
                || (int) $leg->currency_id !== (int) $order->currency_id || bccomp((string) $leg->shipping_amount, '0.00', 2) !== 0) {
                throw $invalid();
            }

            $legTotal = '0.00';
            foreach ($leg->items as $item) {
                $id = (int) $item->order_item_id;
                $gross = bcadd($item->amount, $item->tax_amount, 2);
                $legTotal = bcadd($legTotal, $gross, 2);
                $credited[$id] = [
                    'quantity' => ($credited[$id]['quantity'] ?? 0) + $item->quantity,
                    'gross' => bcadd($credited[$id]['gross'] ?? '0.00', $gross, 2),
                ];
            }
            if (bccomp($legTotal, $leg->amount, 2) !== 0) {
                throw $invalid();
            }
        }

        $balances = $this->lineBalances($order, $lines, true, (int) $first->refund_command_id)['lines'];
        if (count($balances) !== count($lines) || count($credited) !== count($lines)) {
            throw $invalid();
        }

        $received = array_column($lines, 'quantity', 'order_item_id');
        foreach ($balances as $balance) {
            $id = (int) $balance['order_item']->id;
            $credit = $credited[$id] ?? null;
            if ($credit === null || $credit['quantity'] !== $balance['quantity']
                || $credit['quantity'] !== $received[$id]
                || bccomp($credit['gross'], $balance['balance'], 2) !== 0) {
                throw $invalid();
            }
        }

        return ['command_id' => (int) $first->refund_command_id, 'destination' => $first->destination];
    }

    private function refundableShipping(Order $order): string
    {
        $basis = $this->container->make(PaidOrderItemBasisInterface::class)
            ->forOrder((int) $order->tenant_id, (int) $order->id);
        $reserved = Refund::query()->where('tenant_id', $order->tenant_id)->where('order_id', $order->id)
            ->holdsHeadroom()->sum('shipping_amount');
        $remaining = bcsub($basis->paidShipping, (string) $reserved, 2);

        return bccomp($remaining, '0.00', 2) > 0 ? $remaining : '0.00';
    }

    public function refundForCancellation(Order $order): void
    {
        if ($order->status !== OrderStatus::CANCELLED) {
            throw new InvalidRefundTransitionException('Cancellation refund requires a cancelled order.');
        }

        $key = 'order-cancel:'.$order->id;
        $existing = $this->findByIdempotencyKey($order, $key, 'order_cancellation', (int) $order->id);
        if ($existing !== []) {
            $this->dispatchAllocatedRefunds($existing);

            return;
        }

        $remaining = $this->orderHeadroom($order);
        if ($this->isUnsettledGiftCardCancellation($order)) {
            $payments = $this->paymentsForOrderQuery($order)
                ->whereIn('status', [PaymentStatusCode::PAID->value, PaymentStatusCode::PARTIAL_REFUND->value, PaymentStatusCode::REFUNDED->value])
                ->orderBy('id')->get();
            $available = '0.00';
            foreach ($this->fundingRails($order, $payments) as $rail) {
                $available = bcadd($available, $rail['capacity'], 2);
            }
            if (bccomp($available, $remaining, 2) < 0) {
                $remaining = $available;
            }
        }
        if ($order->late_cancellation_capture_amount !== null
            && bccomp((string) $order->late_cancellation_capture_amount, $remaining, 2) < 0) {
            $remaining = (string) $order->late_cancellation_capture_amount;
        }
        if (bccomp($remaining, '0.00', 2) <= 0) {
            return;
        }

        $lines = $order->items()->orderBy('id')->pluck('id')
            ->map(static fn ($id): array => ['order_item_id' => (int) $id, 'quantity' => 0])->all();
        $this->initiate($order, $lines, $remaining, reason: 'order-cancelled', idempotencyKey: $key,
            sourceType: 'order_cancellation', sourceId: (int) $order->id);
    }

    /**
     * Collapse repeated order_item_id entries into one.
     *
     * Each line's balance is computed against the same unmodified
     * order_items.refunded_amount, so a line named twice would contribute its
     * balance to the total twice — inflating the ceiling that planAllocation()
     * and validateAmount() trust, and colliding on the
     * UNIQUE(refund_id, order_item_id) index when both entries land in the same
     * payment leg. The surviving entry takes the widest requested quantity: an
     * entry with no quantity means "all remaining units" and therefore wins
     * outright.
     *
     * @param  list<array{order_item_id:int, quantity?:int}>  $lines
     * @return list<array{order_item_id:int, quantity?:int}>
     */
    private function mergeDuplicateLines(array $lines): array
    {
        $merged = [];

        foreach ($lines as $line) {
            $id = (int) $line['order_item_id'];
            if (isset($line['quantity']) && (int) $line['quantity'] < 0) {
                throw new InvalidRefundLineException;
            }

            if (! isset($merged[$id])) {
                $merged[$id] = ['order_item_id' => $id];

                if (isset($line['quantity'])) {
                    $merged[$id]['quantity'] = (int) $line['quantity'];
                }

                continue;
            }

            if ((isset($merged[$id]['quantity']) && (int) $merged[$id]['quantity'] === 0)
                !== (isset($line['quantity']) && (int) $line['quantity'] === 0)) {
                throw new InvalidRefundLineException;
            }

            // Already unbounded — nothing can widen it further.
            if (! isset($merged[$id]['quantity'])) {
                continue;
            }

            if (! isset($line['quantity'])) {
                unset($merged[$id]['quantity']);

                continue;
            }

            if (((int) $merged[$id]['quantity'] === 0) !== ((int) $line['quantity'] === 0)) {
                throw new InvalidRefundLineException;
            }
            $merged[$id]['quantity'] = max($merged[$id]['quantity'], (int) $line['quantity']);
        }

        return array_values($merged);
    }

    /**
     * amount − SUM(refunds.amount WHERE status IN pending, manual_pending,
     * succeeded) for this payment, clamped at zero.
     *
     * This is the SHARED ceiling: on a 079-multi-vendor-checkout invoice
     * payment, every sibling order's refunds reserve against the same
     * payment row, so this already nets out what siblings have drawn.
     */
    public function availableHeadroom(Payment $payment): string
    {
        $reserved = $this->refundRepository->reservedHeadroom((int) $payment->id);
        $available = bcsub((string) $payment->amount, $reserved, 2);

        return bccomp($available, '0', 2) < 0 ? '0.00' : $available;
    }

    /**
     * orders.grand_total − SUM(refunds.amount WHERE order_id = this order AND
     * status IN pending, manual_pending, succeeded), clamped at zero.
     *
     * The PER-ORDER ceiling (079-multi-vendor-checkout): an invoice payment
     * of 100.00 shared by orders A (60.00) and B (40.00) must never give A
     * 100.00 of headroom just because the payment row can absorb it. In-flight
     * rows for THIS order count, so a second refund cannot be planned against
     * A while the first is still pending/manual_pending.
     */
    private function orderHeadroom(Order $order): string
    {
        $reserved = $this->refundRepository->reservedForOrder((int) $order->id);
        $available = bcsub((string) $order->grand_total, $reserved, 2);

        return bccomp($available, '0', 2) < 0 ? '0.00' : $available;
    }

    /**
     * Every payment that funded this order.
     *
     * Pre-079 an order carried its own payments (payments.order_id). Since
     * 079-multi-vendor-checkout one checkout produces N single-vendor orders
     * under one umbrella Invoice, and the ONE payment for the whole basket is
     * stored with payments.invoice_id = invoice.id and payments.order_id NULL.
     * Both shapes are matched here: `order_id = order.id OR (order.invoice_id
     * IS NOT NULL AND invoice_id = order.invoice_id)`. Callers layer their own
     * status filter / lock / ordering on top exactly as before. tenant_id is
     * kept as an explicit predicate for defence in depth.
     */
    private function paymentsForOrderQuery(Order $order): Builder
    {
        $invoiceId = $order->invoice_id === null ? null : (int) $order->invoice_id;

        return Payment::query()
            ->where('tenant_id', $order->tenant_id)
            ->where(static function (Builder $query) use ($order, $invoiceId): void {
                $query->where('order_id', $order->id);

                if ($invoiceId !== null) {
                    $query->orWhere('invoice_id', $invoiceId);
                }
            });
    }

    /**
     * Pro-rata split of one payment leg's amount across the still-open
     * lines, by remaining balance, using a largest-remainder allocator in
     * integer cents so that (1) SUM(amount + tax_amount) across the
     * returned rows equals legAmount exactly and (2) no single line ever
     * receives more than its own remaining balance — fixing BUG-008, where
     * uncapped last-line absorption could push a rounding remainder past
     * that line's headroom.
     *
     * Quantity is derived from each row's own share (share ÷ unit gross), NOT
     * copied from the request: a split-tender order allocates one line across
     * several legs, and writing the full requested quantity on every leg would
     * inflate order_items.refunded_qty by the number of legs.
     *
     * @param  list<array{order_item: OrderItem, balance: string, quantity: int, unit_gross: string, tax_ratio: string}>  $balancedLines
     * @return list<array{order_item_id: int, quantity: int, amount: string, tax_amount: string}>
     */
    public function splitAllocationAcrossLines(array $balancedLines, string $legAmount): array
    {
        $totalBalance = $this->sumLineBalances($balancedLines);

        if (bccomp($totalBalance, '0', 2) <= 0 || bccomp($legAmount, '0', 2) <= 0) {
            return [];
        }

        if (bccomp($legAmount, $totalBalance, 2) > 0) {
            // Should never happen given upstream headroom/balance checks —
            // fail closed instead of silently exceeding every line's cap.
            throw new RefundAmountExceededException(
                requested: $legAmount,
                available: $totalBalance,
            );
        }

        $lines = array_values($balancedLines);
        $legCents = (int) bcmul($legAmount, '100', 0);

        $balanceCents = [];
        $shareCents = [];
        $fractions = [];

        foreach ($lines as $index => $line) {
            $lineBalanceCents = (int) bcmul($line['balance'], '100', 0);
            $balanceCents[$index] = $lineBalanceCents;

            $idealCents = bcmul((string) $legCents, bcdiv($line['balance'], $totalBalance, 10), 10);
            $floorCents = (int) bcdiv($idealCents, '1', 0);

            // Cap at the line's own headroom — the invariant BUG-008 broke.
            $shareCents[$index] = min($floorCents, $lineBalanceCents);
            $fractions[$index] = bcsub($idealCents, (string) $floorCents, 10);
        }

        $allocatedCents = array_sum($shareCents);
        $remainderCents = $legCents - $allocatedCents;

        if ($remainderCents > 0) {
            // Distribute the remainder one cent at a time, largest fractional
            // remainder first, to lines that still have headroom — a
            // deterministic largest-remainder allocation that never exceeds
            // a capped line's balance.
            $priority = array_keys($fractions);
            usort($priority, static function (int $a, int $b) use ($fractions): int {
                $cmp = bccomp($fractions[$b], $fractions[$a], 10);

                return $cmp !== 0 ? $cmp : $a <=> $b;
            });

            foreach ($priority as $index) {
                if ($remainderCents <= 0) {
                    break;
                }

                $capacity = $balanceCents[$index] - $shareCents[$index];

                if ($capacity <= 0) {
                    continue;
                }

                $give = min($capacity, $remainderCents);
                $shareCents[$index] += $give;
                $remainderCents -= $give;
            }
        }

        $result = [];

        foreach ($lines as $index => $line) {
            if ($shareCents[$index] <= 0) {
                continue;
            }

            $share = bcdiv((string) $shareCents[$index], '100', 2);
            // Legacy-basis tax: round HALF UP to the cent — truncation here
            // understated tax on partial refunds and credit notes (M6).
            // amount + tax == share still holds exactly because the residual
            // net is computed at scale 2 from the same share.
            $tax = MoneyMath::roundHalfUp(bcmul($share, $line['tax_ratio'], 6), 2);
            if (isset($line['paid_tax_numerator'], $line['paid_tax_denominator'])) {
                $cumulative = bcadd($share, $line['prior_gross'] ?? '0.00', 2);
                $targetTax = bcdiv(bcmul($cumulative, $line['paid_tax_numerator'], 4), $line['paid_tax_denominator'], 2);
                $tax = bcsub($targetTax, $line['prior_tax'] ?? '0.00', 2);
                if (bccomp($tax, '0.00', 2) < 0) {
                    $tax = '0.00';
                }
            }
            if (isset($line['paid_tax_numerator']) && bccomp($tax, $share, 2) > 0) {
                $tax = $share;
            }
            $net = bcsub($share, $tax, 2);

            $result[] = [
                'order_item_id' => $line['order_item']->id,
                'quantity' => $this->quantityForShare($line, $share),
                'amount' => $net,
                'tax_amount' => $tax,
            ];
        }

        return $result;
    }

    /**
     * Allocate + persist refunds (one header per payment leg) for an
     * already-locked set of line balances, then recompute derived caches.
     * Opens its own transaction — nests safely (via savepoint) inside a
     * caller's outer DB::transaction (e.g. initiate()).
     *
     * @param  list<array{order_item: OrderItem, balance: string, quantity: int, tax_ratio: string}>  $balancedLines
     * @return list<Refund>
     */
    public function allocate(Order $order, array $balancedLines, string $amount, ?object $actor = null, ?string $reason = null, bool $isWalletDestination = false, ?RefundCommand $command = null, string $shippingBalance = '0.00'): array
    {
        return DB::transaction(function () use ($order, $balancedLines, $amount, $actor, $reason, $isWalletDestination, $command, $shippingBalance): array {
            if ($order->is_gift_card_purchase) {
                $this->container->make(GiftCardPurchaseInterface::class)
                    ->authorizePurchaseRefund($order, $amount, $isWalletDestination);
            }
            $plan = $this->planAllocation($order, [
                'lines' => $balancedLines,
                'total_balance' => bcadd($this->sumLineBalances($balancedLines), $shippingBalance, 2),
            ], $amount, lock: true);
            if ($command?->source_type === 'order_quantity_reduction') {
                $plan['legs'] = $this->assignReductionUnitsOnce($plan['legs'], $balancedLines);
            }

            $refunds = [];

            foreach ($plan['legs'] as $leg) {
                $payment = $leg['payment'];

                // BE-4: an online leg whose gateway cannot ever execute must
                // fail the whole command here — before ANY leg row exists —
                // instead of committing a PENDING row that no webhook, sweep
                // or operator action could ever settle.
                if (! $isWalletDestination && $leg['rail'] === RefundFundingRail::EXTERNAL
                    && $payment !== null && $leg['kind'] !== GatewayKind::MANUAL) {
                    $this->assertGatewayReadyForRefund($payment);
                }

                // A manual leg is COMMITTED manual_pending (REQ-052-002), not
                // written pending and transitioned afterwards: process() runs
                // outside this transaction, so a failure there would strand the
                // row in `pending` — unreachable by settle() (needs
                // manual_pending) and by any webhook (manual gateways have
                // none). An unresolvable driver falls back to `pending`, the
                // conservative side: never record money as owed out-of-band
                // unless the driver actually said so.
                $initialStatus = $leg['rail'] === RefundFundingRail::EXTERNAL && $leg['kind'] === GatewayKind::MANUAL
                    ? RefundStatus::MANUAL_PENDING
                    : RefundStatus::PENDING;

                // A Wallet-destination refund is immediately successful via the
                // internal path (no external gateway); stamp the destination.
                if ($isWalletDestination) {
                    $initialStatus = RefundStatus::PENDING;
                }

                $refund = $this->refundRepository->create([
                    'tenant_id' => (int) $order->tenant_id,
                    'payment_id' => $payment?->id,
                    'order_id' => $order->id,
                    'refund_command_id' => $command?->id,
                    'amount' => $leg['amount'],
                    'shipping_amount' => $leg['shipping_amount'],
                    'funding_rail' => $leg['rail'],
                    'currency_id' => $payment?->currency_id ?? $order->currency_id,
                    'reason' => $reason,
                    'status' => $initialStatus,
                    'destination' => $isWalletDestination
                        ? RefundDestination::WALLET->value
                        : RefundDestination::ORIGINAL_PAYMENT->value,
                    'initiated_by_type' => $actor?->getMorphClass(),
                    'initiated_by_id' => $actor?->getKey(),
                ]);

                $this->writeHistory(
                    $refund,
                    null,
                    $initialStatus,
                    $actor,
                    $initialStatus === RefundStatus::MANUAL_PENDING
                        ? 'Refund allocated — manual gateway, awaiting settlement.'
                        : 'Refund allocated.',
                );

                foreach ($leg['items'] as $item) {
                    RefundItem::create([
                        'refund_id' => $refund->id,
                        'order_item_id' => $item['order_item_id'],
                        'quantity' => $item['quantity'],
                        'amount' => $item['amount'],
                        'tax_amount' => $item['tax_amount'],
                    ]);
                }

                $refunds[] = $refund;
            }

            $this->syncCaches($order);

            return $refunds;
        });
    }

    /**
     * Shared allocation math for preview() and allocate(): lock (or not)
     * the order's paid/partial_refund payments oldest-first, and walk them
     * allocating min(headroom, remaining) per leg, splitting each leg's
     * lines via splitAllocationAcrossLines(). No writes happen here —
     * callers decide whether to persist the resulting plan.
     *
     * "The order's payments" means its own order_id-linked rows PLUS its
     * parent invoice's payments (see paymentsForOrderQuery()). Before the
     * payment walk the request is capped at the order's own ceiling
     * (orderHeadroom()) — a request above it fails closed here rather than
     * being silently trimmed, so the persisted legs always sum to exactly
     * the amount the caller asked for.
     *
     * @param  array{lines: list<array{order_item: OrderItem, balance: string, quantity: int, unit_gross: string, tax_ratio: string}>, total_balance: string}  $balances
     * @return array{lines: list<array{order_item: OrderItem, balance: string, quantity: int, unit_gross: string, tax_ratio: string}>, legs: list<array{payment: Payment, amount: string, kind: GatewayKind|null, items: list<array{order_item_id: int, quantity: int, amount: string, tax_amount: string}>}>}
     */
    private function planAllocation(Order $order, array $balances, string $amount, bool $lock): array
    {
        if (bccomp($amount, $balances['total_balance'], 2) > 0) {
            throw new RefundAmountExceededException(
                requested: $amount,
                available: $balances['total_balance'],
            );
        }

        // Per-order cap (079): on a shared invoice payment the payment-level
        // headroom below is the SHARED ceiling across sibling orders; this
        // order may never draw more than its own grand_total minus what it
        // has already reserved (pending / manual_pending / succeeded).
        $orderHeadroom = $this->orderHeadroom($order);

        if (bccomp($amount, $orderHeadroom, 2) > 0) {
            throw new RefundAmountExceededException(
                'Requested refund amount exceeds the order\'s remaining refundable total.',
                $amount,
                $orderHeadroom,
            );
        }

        $paymentsQuery = $this->paymentsForOrderQuery($order)
            ->whereIn('status', [PaymentStatusCode::PAID->value, PaymentStatusCode::PARTIAL_REFUND->value, PaymentStatusCode::REFUNDED->value])
            ->orderBy('id');

        if ($lock) {
            $paymentsQuery->lockForUpdate();
        }

        $funding = $this->fundingRails($order, $paymentsQuery->get());
        $headroom = array_sum(array_map(fn (array $rail): int => $this->toCents($rail['capacity']), $funding));
        $requested = $this->toCents($amount);
        if ($requested > $headroom) {
            throw new RefundAmountExceededException('Requested refund amount exceeds available payment headroom.',
                $amount, bcdiv((string) $headroom, '100', 2));
        }

        // Cumulative division distributes exact minor units across the
        // remaining original tenders without exceeding any individual cap.
        $cumulative = 0;
        $previous = 0;
        $mixedTender = collect($funding)->contains(fn (array $rail): bool => $rail['rail'] !== RefundFundingRail::EXTERNAL);

        $remainingLines = $balances['lines'];
        $remainingAmount = $amount;
        $legs = [];

        $wallet = collect($funding)->firstWhere('rail', RefundFundingRail::WALLET);
        if ($wallet !== null) {
            [$remainingLines, $walletLeg] = $this->allocateWalletComponents($order, $remainingLines, $amount);
            $remainingAmount = bcsub($amount, $walletLeg['amount'], 2);
            if (bccomp($walletLeg['amount'], $wallet['capacity'], 2) > 0) {
                throw new InvalidRefundTransitionException('Captured wallet tender does not reconcile with the refund.');
            }
            if (bccomp($walletLeg['amount'], '0', 2) > 0) {
                $legs[] = $walletLeg;
            }
            $headroom -= $this->toCents($wallet['capacity']);
            $requested = $this->toCents($remainingAmount);
            $funding = array_filter($funding, fn (array $rail): bool => $rail['rail'] !== RefundFundingRail::WALLET);
            if ($requested > $headroom) {
                throw new InvalidRefundTransitionException('The selected items exceed attributable payment funding.');
            }
        }

        foreach ($funding as $rail) {
            if ($mixedTender) {
                $cumulative += $this->toCents($rail['capacity']);
                $next = (int) bcdiv(bcmul((string) $requested, (string) $cumulative, 0), (string) $headroom, 0);
                $legAmount = bcdiv((string) ($next - $previous), '100', 2);
                $previous = $next;
            } else {
                $legAmount = bccomp($rail['capacity'], $remainingAmount, 2) < 0 ? $rail['capacity'] : $remainingAmount;
            }

            if (bccomp($legAmount, '0', 2) <= 0) {
                continue;
            }

            $lineBalance = $this->sumLineBalances($remainingLines);
            $merchandise = bccomp($legAmount, $lineBalance, 2) < 0 ? $legAmount : $lineBalance;
            $items = bccomp($merchandise, '0.00', 2) > 0 ? $this->splitAllocationAcrossLines($remainingLines, $merchandise) : [];

            $legs[] = [
                'payment' => $rail['payment'],
                'rail' => $rail['rail'],
                'amount' => $legAmount,
                'shipping_amount' => bcsub($legAmount, $merchandise, 2),
                'kind' => $rail['payment'] !== null ? $this->gatewayKindFor($rail['payment']) : null,
                'items' => $items,
            ];

            // Consume this leg's allocation from the running line balances so
            // the next payment leg cannot double-allocate the same capacity.
            $remainingLines = $this->reduceLineBalances($remainingLines, $items);
            $remainingAmount = bcsub($remainingAmount, $legAmount, 2);
        }

        if (bccomp($remainingAmount, '0', 2) > 0) {
            throw new RefundAmountExceededException(
                'Requested refund amount exceeds available payment headroom.',
                $amount,
                bcsub($amount, $remainingAmount, 2),
            );
        }

        return ['lines' => $remainingLines, 'legs' => $legs];
    }

    private function allocateWalletComponents(Order $order, array $lines, string $amount): array
    {
        $components = $this->container->make(WalletRefundInterface::class)
            ->refundableComponents((int) $order->tenant_id, (int) $order->id);
        if ($components === []) {
            throw new InvalidRefundTransitionException('Captured wallet allocations require reconciliation.');
        }
        $pending = Refund::query()->where('tenant_id', $order->tenant_id)->where('order_id', $order->id)
            ->where('funding_rail', RefundFundingRail::WALLET->value)
            ->holdsHeadroom();
        $reserved = RefundItem::query()->whereIn('refund_id', (clone $pending)->select('id'))
            ->selectRaw('order_item_id, SUM(amount + tax_amount) AS gross')->groupBy('order_item_id')->pluck('gross', 'order_item_id');

        $gross = $this->sumLineBalances($lines);
        $merchandise = bccomp($gross, $amount, 2) > 0 ? $amount : $gross;
        $targets = collect($this->splitAllocationAcrossLines($lines, $merchandise))->keyBy('order_item_id');
        $walletItems = [];
        $requestedLines = [];
        $walletAmount = '0.00';
        foreach ($lines as $line) {
            $id = $line['order_item']->id;
            $target = $targets->get($id);
            if ($target === null) {
                continue;
            }
            $requested = bcadd($target['amount'], $target['tax_amount'], 2);
            $remaining = bcsub($line['paid_gross'], $line['prior_gross'], 2);
            $wallet = bcsub($components['items'][$id] ?? '0.00', (string) ($reserved[$id] ?? '0.00'), 2);
            $share = $this->componentShare($requested, $wallet, $remaining);
            $line['balance'] = $requested;
            $line['quantity'] = $target['quantity'];
            $requestedLines[] = $line;
            if (bccomp($share, '0', 2) > 0) {
                $walletItems[] = $this->splitAllocationAcrossLines([$line], $share)[0];
                $walletAmount = bcadd($walletAmount, $share, 2);
            }
        }
        $shipping = '0.00';
        if (bccomp($amount, $merchandise, 2) > 0) {
            $available = bcsub($components['shipping'], (string) $pending->sum('shipping_amount'), 2);
            $shipping = $this->componentShare(bcsub($amount, $merchandise, 2), $available, $this->refundableShipping($order));
        }

        return [$this->reduceLineBalances($requestedLines, $walletItems), [
            'rail' => RefundFundingRail::WALLET, 'kind' => null, 'payment' => null,
            'items' => $walletItems, 'amount' => bcadd($walletAmount, $shipping, 2), 'shipping_amount' => $shipping,
        ]];
    }

    private function componentShare(string $requested, string $wallet, string $available): string
    {
        if (bccomp($wallet, '0', 2) < 0 || bccomp($wallet, $available, 2) > 0 || bccomp($requested, $available, 2) > 0) {
            throw new InvalidRefundTransitionException('Captured wallet allocation conflicts with remaining component headroom.');
        }

        return bcdiv(bcmul($requested, $wallet, 4), $available, 2);
    }

    /** @return list<array{payment: ?Payment, rail: RefundFundingRail, capacity: string}> */
    private function fundingRails(Order $order, Collection $payments): array
    {
        $rails = [];
        $hasTraceableFunding = false;
        $hasInternal = bccomp((string) ($order->wallet_total ?? '0.00'), '0.00', 2) > 0
            || bccomp((string) ($order->gift_card_total ?? '0.00'), '0.00', 2) > 0;

        foreach ($payments as $payment) {
            if ((int) $payment->currency_id !== (int) $order->currency_id) {
                continue;
            }

            $allocations = $payment->frozenOrderAllocations();
            $allocation = $allocations?->firstWhere('order_id', (int) $order->id);
            if ($allocations !== null && $allocation === null) {
                continue;
            }
            $capacity = $this->availableHeadroom($payment);
            if ($allocation !== null) {
                $hasTraceableFunding = true;
                $reserved = Refund::query()->where('tenant_id', $order->tenant_id)->where('order_id', $order->id)
                    ->where('payment_id', $payment->id)->holdsHeadroom()->sum('amount');
                $orderCapacity = bcsub($allocation->external_amount, (string) $reserved, 2);
                if (bccomp($orderCapacity, $capacity, 2) < 0) {
                    $capacity = $orderCapacity;
                }
            } elseif ($hasInternal) {
                $singleOwner = (int) $payment->order_id === (int) $order->id || ($payment->invoice_id !== null
                    && $payment->invoice?->orders()->where('tenant_id', $order->tenant_id)->count() === 1);
                if (! $singleOwner) {
                    // A legacy shared payment has no retained per-seller
                    // tender allocation. Its exact amount needs review.
                    continue;
                }
                $hasTraceableFunding = true;
            }

            if (bccomp($capacity, '0.00', 2) > 0) {
                $rails[] = ['payment' => $payment, 'rail' => RefundFundingRail::EXTERNAL, 'capacity' => $capacity];
            }
        }

        if (! $hasInternal) {
            return $rails;
        }
        $legacyRefund = Refund::query()->where('tenant_id', $order->tenant_id)->where('order_id', $order->id)
            ->holdsHeadroom()->whereNull('funding_rail')->exists();
        if ($legacyRefund || (! $hasTraceableFunding && ($order->external_payment_due === null || bccomp((string) $order->external_payment_due, '0', 2) > 0))) {
            throw new InvalidRefundTransitionException('Historical tender allocations require reconciliation.');
        }

        $wallet = $this->container->make(OrderWalletPaymentRepository::class)
            ->findForOrder((int) $order->tenant_id, (int) $order->id);
        $walletCaptured = $wallet !== null && $wallet->status === OrderWalletPaymentStatus::CAPTURED
            && (int) $wallet->user_id === (int) $order->user_id && (int) $wallet->currency_id === (int) $order->currency_id
            ? (string) $wallet->captured_amount : '0.00';
        $giftCardCaptured = (string) OrderGiftCardRedemption::query()->where('tenant_id', $order->tenant_id)
            ->where('order_id', $order->id)->where('currency_id', $order->currency_id)->sum('amount_used');

        if ($this->isUnsettledGiftCardCancellation($order)
            && bccomp($walletCaptured, '0', 2) === 0 && bccomp($giftCardCaptured, '0', 2) === 0) {
            // A failed settlement savepoint retained no internal capture.
            // Only the independently traced external payment may be refunded.
            return $rails;
        }

        if (bccomp($walletCaptured, (string) ($order->wallet_total ?? '0'), 2) !== 0
            || bccomp($giftCardCaptured, (string) ($order->gift_card_total ?? '0'), 2) !== 0) {
            throw new InvalidRefundTransitionException('Captured internal tender does not match the purchased order.');
        }

        foreach ([RefundFundingRail::WALLET->value => $walletCaptured, RefundFundingRail::GIFT_CARD->value => $giftCardCaptured] as $rail => $captured) {
            $reserved = Refund::query()->where('tenant_id', $order->tenant_id)->where('order_id', $order->id)
                ->where('funding_rail', $rail)->holdsHeadroom()->sum('amount');
            $capacity = bcsub($captured, (string) $reserved, 2);
            if (bccomp($capacity, '0.00', 2) > 0) {
                $rails[] = ['payment' => null, 'rail' => RefundFundingRail::from($rail), 'capacity' => $capacity];
            }
        }

        return $rails;
    }

    private function isUnsettledGiftCardCancellation(Order $order): bool
    {
        return $order->status === OrderStatus::CANCELLED
            && $order->gift_card_settlement_error !== null
            && $order->settlement_completed_at === null && $order->internal_tenders_committed_at === null;
    }

    /**
     * How many whole units a given money share represents on a line.
     *
     * A share that consumes the line's entire remaining balance takes the
     * line's whole remaining quantity (so rounding can never strand the last
     * unit); a partial share floors to whole units and is clamped to what the
     * line still has left.
     *
     * @param  array{order_item: OrderItem, balance: string, quantity: int, unit_gross: string, tax_ratio: string}  $line
     */
    private function quantityForShare(array $line, string $share): int
    {
        if ($line['quantity'] <= 0) {
            return 0;
        }

        if (bccomp($share, $line['balance'], 2) >= 0) {
            return $line['quantity'];
        }

        if (bccomp($line['unit_gross'], '0', 4) <= 0) {
            return $line['quantity'];
        }

        $units = (int) bcdiv($share, $line['unit_gross'], 0);

        return max(0, min($units, $line['quantity']));
    }

    /**
     * @param  list<array{order_item: OrderItem, balance: string, quantity: int, unit_gross: string, tax_ratio: string}>  $balancedLines
     * @param  list<array{order_item_id: int, quantity: int, amount: string, tax_amount: string}>  $allocatedItems
     * @return list<array{order_item: OrderItem, balance: string, quantity: int, unit_gross: string, tax_ratio: string}>
     */
    private function reduceLineBalances(array $balancedLines, array $allocatedItems): array
    {
        $consumedByOrderItem = [];
        $consumedQtyByOrderItem = [];
        $taxByOrderItem = [];

        foreach ($allocatedItems as $item) {
            $share = bcadd($item['amount'], $item['tax_amount'], 2);
            $id = $item['order_item_id'];
            $consumedByOrderItem[$id] = bcadd($consumedByOrderItem[$id] ?? '0.00', $share, 2);
            $consumedQtyByOrderItem[$id] = ($consumedQtyByOrderItem[$id] ?? 0) + $item['quantity'];
            $taxByOrderItem[$id] = bcadd($taxByOrderItem[$id] ?? '0.00', $item['tax_amount'], 2);
        }

        $result = [];

        foreach ($balancedLines as $line) {
            $id = $line['order_item']->id;
            $newBalance = bcsub($line['balance'], $consumedByOrderItem[$id] ?? '0.00', 2);

            if (bccomp($newBalance, '0', 2) > 0) {
                $line['balance'] = $newBalance;
                // Quantity must shrink with the balance, or a later leg could
                // re-claim units an earlier leg already recorded.
                $line['quantity'] = max(0, $line['quantity'] - ($consumedQtyByOrderItem[$id] ?? 0));
                $line['prior_gross'] = bcadd($line['prior_gross'] ?? '0.00', $consumedByOrderItem[$id] ?? '0.00', 2);
                $line['prior_tax'] = bcadd($line['prior_tax'] ?? '0.00', $taxByOrderItem[$id] ?? '0.00', 2);
                $result[] = $line;
            }
        }

        return $result;
    }

    /**
     * Resolve a payment's driver kind, degrading to null rather than throwing.
     *
     * `payment-gateway.{provider}` is a container binding owned by Payment; a
     * provider with no registered driver (retired, or a row predating the
     * driver) must not turn a refund preview or allocation into a 500.
     */
    private function gatewayKindFor(Payment $payment): ?GatewayKind
    {
        try {
            return $this->container
                ->make("payment-gateway.{$payment->provider->value}")
                ->capabilities()
                ->kind;
        } catch (Throwable $e) {
            Log::warning('Refund could not resolve a payment gateway driver.', [
                'payment_id' => $payment?->id,
                'provider' => $payment->provider->value,
                'error' => $e->getMessage(),
            ]);

            return null;
        }
    }

    /**
     * BE-4: an online refund leg may only be committed when a gateway driver
     * is bound AND the tenant has a gateway configuration row for the
     * provider. Anything less produced a PENDING row that could never leave
     * that state (audit M1) — it is a 422 domain error before allocation
     * instead.
     */
    private function assertGatewayReadyForRefund(Payment $payment): void
    {
        try {
            $this->container->make("payment-gateway.{$payment->provider->value}");
        } catch (Throwable) {
            throw new InvalidRefundTransitionException(__('refund::app.refunds.gateway-unavailable', [
                'provider' => $payment->provider->value,
            ]));
        }

        $configured = PaymentGateway::query()->where('tenant_id', $payment->tenant_id)
            ->where('provider', PaymentGatewayProviderCode::tryFromWire($payment->provider->value)?->value ?? 0)
            ->exists();
        if (! $configured) {
            throw new InvalidRefundTransitionException(__('refund::app.refunds.gateway-unavailable', [
                'provider' => $payment->provider->value,
            ]));
        }
    }

    private function sumLineBalances(array $balancedLines): string
    {
        $total = '0.00';

        foreach ($balancedLines as $line) {
            $total = bcadd($total, $line['balance'], 2);
        }

        return $total;
    }

    public function preview(Order $order, array $lines, string $amount, string $method = 'gateway'): array
    {
        $this->assertDestinationAvailable($order, $method);
        $balances = $this->refundableBalanceForLines($order, $lines, lockForUpdate: false);

        // Reuses the exact same planAllocation() code path initiate() uses,
        // so a preview and the refund that follows it cannot disagree
        // (REQ-052-008) — no writes and no retained locks happen here.
        $plan = $this->planAllocation($order, $balances, $amount, lock: false);

        $lineSummaries = array_map(static fn (array $line): array => [
            'order_item_id' => $line['order_item']->id,
            'refundable_balance' => $line['balance'],
            'refundable_quantity' => $line['quantity'],
            'tax_ratio' => $line['tax_ratio'],
        ], $balances['lines']);

        // Kind comes from the same planAllocation() pass initiate() uses, so
        // "this leg will settle manually" in a preview is the same decision
        // the refund itself makes (REQ-052-008).
        $legs = array_map(static function (array $leg) use ($method): array {
            $payment = $leg['payment'];

            return [
                'payment_id' => $payment?->id,
                'funding_rail' => $leg['rail']->value,
                'destination' => ($method === 'wallet' ? RefundDestination::WALLET : RefundDestination::ORIGINAL_PAYMENT)->value,
                'amount' => $leg['amount'],
                'kind' => $leg['kind']?->value,
                'settles_manually' => $method !== 'wallet' && $leg['kind'] === GatewayKind::MANUAL,
                'provider' => $payment?->provider?->value,
            ];
        }, $plan['legs']);

        return [
            'total_refundable' => $balances['total_balance'],
            'requested_amount' => $amount,
            'lines' => $lineSummaries,
            'legs' => $legs,
        ];
    }

    public function initiate(
        Order $order,
        array $lines,
        string $amount,
        ?object $actor = null,
        string $method = 'gateway',
        ?string $reason = null,
        ?string $idempotencyKey = null,
        ?string $sourceType = null,
        ?int $sourceId = null,
    ): array {
        // A Wallet-destination refund is an internal store-credit credit:
        // it becomes successful through Refund's internal path (no external
        // gateway call) and dispatches RefundSucceeded so Wallet credits
        // idempotently. Refund remains the authority for status and amount.
        $terms = $this->mergeDuplicateLines($lines);
        usort($terms, static fn (array $left, array $right): int => $left['order_item_id'] <=> $right['order_item_id']);
        $fingerprint = hash('sha256', json_encode([(int) $order->id, (int) $order->currency_id, bcadd($amount, '0', 2),
            $method, $reason, $sourceType, $sourceId, $terms], JSON_THROW_ON_ERROR));
        $isWalletDestination = $method === 'wallet';

        // A non-positive amount is not a valid financial command — every
        // caller (FormRequest or a direct service consumer such as
        // OrderReturn) must fail closed here rather than produce a
        // "successful" empty allocation (API-001).
        if (bccomp($amount, '0', 2) <= 0) {
            throw new RefundAmountExceededException('Refund amount must be greater than zero.');
        }

        // Replay: one business decision creates at most one allocation
        // group (BUG-004). A repeated call with the same tenant-scoped key
        // reuses the original legs instead of allocating again — but those
        // legs still go through dispatch. Otherwise a retry of a request
        // that committed allocation and then died before process() would
        // return stranded PENDING rows and never call the gateway.
        if ($idempotencyKey !== null) {
            $existing = $this->findByIdempotencyKey($order, $idempotencyKey, $sourceType, $sourceId, $fingerprint);

            if ($existing !== []) {
                return $this->dispatchAllocatedRefunds($existing);
            }
        }

        $this->assertDestinationAvailable($order, $method);
        $includeShipping = $sourceType === 'order_cancellation'
            && $sourceId === (int) $order->id
            && $order->status === OrderStatus::CANCELLED;

        // Allocation + persistence happen inside one transaction, which
        // closes before any external gateway call (REQ-052-009).
        try {
            $refunds = DB::transaction(function () use ($order, $lines, $amount, $actor, $reason, $isWalletDestination, $idempotencyKey, $sourceType, $sourceId, $includeShipping, $fingerprint): array {
                DB::table('tenants')->where('id', $order->tenant_id)->lockForUpdate()->first();
                $order = Order::query()->where('tenant_id', $order->tenant_id)->lockForUpdate()->findOrFail($order->id);
                if ($isWalletDestination) {
                    $this->assertDestinationAvailable($order, 'wallet');
                }
                $guard = $this->container->make(OrderAmendmentGuardInterface::class);
                $blocked = $sourceType === 'order_quantity_reduction'
                    ? ! $guard->matchesPendingQuantityReduction((int) $order->tenant_id, (int) $order->id, (int) $sourceId)
                    : $guard->hasPendingQuantityReduction((int) $order->tenant_id, (int) $order->id);
                if ($blocked) {
                    throw new InvalidRefundTransitionException(__('order::amendments.not-editable'));
                }
                $tenantId = (int) $order->tenant_id;
                $orderId = (int) $order->id;
                $lineIds = array_column($lines, 'order_item_id');
                if (($sourceType === null && $this->container->make(ReturnServiceInterface::class)->blocksStandaloneRefund($tenantId, $orderId, $lineIds))
                    || ($sourceType === 'return' && $this->refundRepository->hasUnattributedStandaloneRefund($tenantId, $orderId, $lineIds))) {
                    throw new InvalidRefundTransitionException(__('orderreturn::operations.refund-source-conflict'));
                }
                $command = RefundCommand::create([
                    'tenant_id' => (int) $order->tenant_id,
                    'order_id' => $order->id,
                    'idempotency_key' => $idempotencyKey,
                    'payload_fingerprint' => $fingerprint,
                    'source_type' => $sourceType,
                    'source_id' => $sourceId,
                    'initiated_by_type' => $actor?->getMorphClass(),
                    'initiated_by_id' => $actor?->getKey(),
                ]);

                $balances = $this->refundableBalanceForLines($order, $lines, lockForUpdate: true);
                $shippingBalance = $includeShipping ? $this->refundableShipping($order) : '0.00';
                $available = bcadd($balances['total_balance'], $shippingBalance, 2);

                if (bccomp($amount, $available, 2) > 0) {
                    throw new RefundAmountExceededException(
                        requested: $amount,
                        available: $available,
                    );
                }

                $refunds = $this->allocate($order, $balances['lines'], $amount, $actor, $reason,
                    isWalletDestination: $isWalletDestination, command: $command, shippingBalance: $shippingBalance);

                // A positive, validated amount must always produce at least one
                // persisted leg — an empty plan can never be reported as a
                // successful refund creation (API-001).
                if ($refunds === []) {
                    throw new RefundAmountExceededException('Refund allocation produced no payable legs.');
                }

                return $refunds;
            });
        } catch (QueryException $e) {
            // A concurrent replay of the same idempotency key raced us to
            // create the RefundCommand row — the other request owns this
            // key. Adopt its legs instead of erroring or double-allocating,
            // then fall through to dispatch. Returning here used to skip
            // process()/settleWalletDestination(), so the caller received
            // PENDING rows as if the refund were finished while the gateway
            // was never called.
            if ($idempotencyKey !== null && $this->isDuplicateKeyViolation($e)) {
                $existing = $this->findByIdempotencyKey($order, $idempotencyKey, $sourceType, $sourceId, $fingerprint);

                if ($existing !== []) {
                    $refunds = $existing;
                } else {
                    throw $e;
                }
            } else {
                throw $e;
            }
        }

        return $this->dispatchAllocatedRefunds($refunds);
    }

    private function assertDestinationAvailable(Order $order, string $method): void
    {
        if ($method === 'wallet' && bccomp((string) ($order->gift_card_total ?? '0'), '0', 2) > 0) {
            throw new InvalidRefundTransitionException(__('giftcard::staff.original_tender_required'));
        }
        if ($method === 'wallet' && ($order->is_guest_checkout || ! $this->container->make(WalletRefundInterface::class)
            ->canCreditCustomer((int) $order->tenant_id, (int) $order->user_id, (int) $order->currency_id))) {
            throw new InvalidRefundTransitionException('The wallet destination cannot accept a credit for this order.');
        }
    }

    private function assignReductionUnitsOnce(array $legs, array $lines): array
    {
        $units = array_column(array_map(fn (array $line): array => [
            'id' => (int) $line['order_item']->id, 'quantity' => $line['quantity'],
        ], $lines), 'quantity', 'id');
        for ($index = count($legs) - 1; $index >= 0; $index--) {
            foreach ($legs[$index]['items'] as &$item) {
                $item['quantity'] = $units[$item['order_item_id']] ?? 0;
                unset($units[$item['order_item_id']]);
            }
            unset($item);
        }

        return $legs;
    }

    /**
     * Run the post-commit gateway / wallet path for already-persisted legs.
     *
     * Safe to call on replay: process() is a no-op for manual and terminal
     * rows, and skips a second provider call once provider_refund_id is set.
     * settleWalletDestination() is row-locked and idempotent on SUCCEEDED.
     *
     * @param  list<Refund>  $refunds
     * @return list<Refund>
     */
    private function dispatchAllocatedRefunds(array $refunds): array
    {
        foreach ($refunds as $index => $refund) {
            try {
                $refunds[$index] = $refund->destination === RefundDestination::WALLET
                    ? $this->settleWalletDestination($refund)
                    : $this->process($refund);
            } catch (Throwable $e) {
                Log::critical('Refund processing failed after allocation was committed.', [
                    'refund_id' => $refund->id,
                    'payment_id' => $refund->payment_id,
                    'error_class' => $e::class,
                ]);
            }
        }

        return $refunds;
    }

    /**
     * @return list<Refund>
     */
    protected function findByIdempotencyKey(Order $order, string $idempotencyKey, ?string $sourceType, ?int $sourceId, ?string $fingerprint = null): array
    {
        $command = RefundCommand::where('tenant_id', $order->tenant_id)
            ->where('idempotency_key', $idempotencyKey)
            ->first();
        if ($command === null) {
            return [];
        }
        $legacyCancellation = $sourceType === 'order_cancellation' && $command->source_type === null
            && $idempotencyKey === 'order-cancel:'.$order->id;
        $storedSourceId = $command->source_id === null ? null : (int) $command->source_id;
        if ((int) $command->order_id !== (int) $order->id
            || ($fingerprint !== null && $command->payload_fingerprint !== null && ! hash_equals($command->payload_fingerprint, $fingerprint))
            || (! $legacyCancellation && ($command->source_type !== $sourceType || $storedSourceId !== $sourceId))) {
            throw new InvalidRefundTransitionException('This refund command key is already in use.');
        }

        return $command->refunds()->where('tenant_id', $order->tenant_id)->where('order_id', $order->id)
            ->effectiveLegs()->get()->all();
    }

    private function isDuplicateKeyViolation(QueryException $e): bool
    {
        // MySQL 1062 = duplicate entry for a unique index; SQLSTATE 23000
        // covers the driver-agnostic integrity-constraint-violation class
        // used by the in-memory SQLite connection the test suite runs on.
        return $e->getCode() === '23000' || (int) ($e->errorInfo[1] ?? 0) === 1062;
    }

    public function process(Refund $refund): Refund
    {
        if ($refund->funding_rail !== null && ($refund->funding_rail !== RefundFundingRail::EXTERNAL
            || $refund->destination === RefundDestination::WALLET)) {
            return $this->settleAllocatedInternalRefund($refund);
        }

        // Manual legs are already committed manual_pending by allocate() and
        // wait on a human settle() — there is nothing to dispatch and nothing
        // that may move their status here.
        if ($refund->status === RefundStatus::MANUAL_PENDING) {
            return $refund;
        }

        // Terminal rows are never re-dispatched (a retry of initiate()'s
        // post-commit loop, or a manual re-process, must be a no-op).
        if ($refund->status === RefundStatus::SUCCEEDED || $refund->status === RefundStatus::FAILED) {
            return $refund;
        }

        // Already handed to the provider — a concurrent idempotency loser
        // or a client retry must not open a second gateway refund.
        if ($refund->provider_refund_id !== null) {
            return $refund;
        }

        $payment = $refund->payment()->where('tenant_id', $refund->tenant_id)->first();
        if ($payment === null) {
            Log::critical('Refund has no associated payment to process.', ['refund_id' => $refund->id]);

            return $refund;
        }

        $kind = $this->gatewayKindFor($payment);

        if ($kind === null) {
            Log::critical('Refund dispatch skipped: no gateway driver bound for this provider.', [
                'refund_id' => $refund->id,
                'payment_id' => $payment->id,
                'provider' => $payment->provider->value,
            ]);

            $this->writeEvent($refund, 'refund.driver_unavailable', ['provider' => $payment->provider->value]);

            return $refund;
        }

        // Legacy/pre-existing rows written before allocate() decided the
        // initial status still get moved onto the manual track here.
        if ($kind === GatewayKind::MANUAL) {
            $this->transitionStatus($refund, RefundStatus::MANUAL_PENDING, null, 'Manual gateway — awaiting settlement.');
            $this->syncCaches($refund->order);

            return $refund->fresh();
        }

        $driver = $this->container->make("payment-gateway.{$payment->provider->value}");

        // Deliberately NOT scoped to is_active — disabling a gateway for new
        // checkout selection must not strand refunds on payments already
        // captured through it (BUG-008 / Payment BUG-008).
        $gateway = PaymentGateway::where('tenant_id', $payment->tenant_id)
            ->where('provider', PaymentGatewayProviderCode::tryFromWire($payment->provider->value)?->value ?? 0)
            ->first();

        if (! $gateway) {
            Log::critical('Refund dispatch skipped: no active payment gateway configured for this provider.', [
                'refund_id' => $refund->id,
                'payment_id' => $payment->id,
                'tenant_id' => $payment->tenant_id,
            ]);

            $this->writeEvent($refund, 'refund.gateway_unavailable', [
                'provider' => $payment->provider->value,
            ]);

            return $refund;
        }

        $binding = ProviderBinding::fingerprint($gateway);
        $claimed = DB::transaction(function () use ($refund, $payment, $binding): bool {
            DB::table('tenants')->where('id', $refund->tenant_id)->lockForUpdate()->first();
            Payment::query()->where('tenant_id', $refund->tenant_id)->whereKey($payment->id)->lockForUpdate()->firstOrFail();
            $locked = Refund::query()->where('tenant_id', $refund->tenant_id)->lockForUpdate()->findOrFail($refund->id);
            if ($locked->status !== RefundStatus::PENDING || $locked->provider_refund_id !== null
                || $locked->dispatch_started_at !== null) {
                return false;
            }

            if ($locked->dispatch_binding_fingerprint !== null && ! hash_equals($locked->dispatch_binding_fingerprint, $binding)) {
                $this->openReconciliation($locked, $payment, 'refund_dispatch_unknown', 'merchant_binding_changed');

                return false;
            }

            // BE-4: an unidentified (dispatched, no provider reference yet)
            // leg on this payment no longer blocks every other refund on it
            // unconditionally. Such a leg holds its amount as headroom, so a
            // new leg may still dispatch whenever the payment can actually
            // cover both — only genuine over-exposure waits.
            $uncertain = Refund::query()->where('tenant_id', $refund->tenant_id)->where('payment_id', $payment->id)
                ->where('id', '!=', $refund->id)->where('status', RefundStatus::PENDING)
                ->whereNotNull('dispatch_started_at')->whereNull('provider_refund_id')->pluck('amount');
            $uncertainHeld = '0.00';
            foreach ($uncertain as $held) {
                $uncertainHeld = bcadd($uncertainHeld, (string) $held, 2);
            }
            $paymentRow = Payment::query()->where('tenant_id', $refund->tenant_id)->whereKey($payment->id)->first();
            if ($paymentRow !== null
                && bccomp(bcadd($uncertainHeld, (string) $locked->amount, 2), (string) $paymentRow->amount, 2) > 0) {
                return false;
            }

            $locked->update(['dispatch_started_at' => now(), 'dispatch_binding_fingerprint' => $binding]);

            return true;
        }, 3);
        if (! $claimed) {
            return $refund->fresh();
        }

        $idempotencyKey = "refund-{$refund->id}";

        try {
            $result = $driver->refund(
                $gateway,
                (string) $payment->provider_transaction_id,
                $this->toCents((string) $refund->amount),
                $idempotencyKey,
            );

            $this->retainDispatchAcknowledgment($refund, $payment, $result);
        } catch (Throwable $e) {
            // The gateway call may have already moved money before this
            // exception surfaced (timeout, dropped ack, …) — REQ-052-009's
            // non-atomic dispatch risk. The refund row is never deleted or
            // reversed; a human reconciles against the gateway dashboard
            // starting from this log line.
            Log::critical('Refund gateway dispatch failed — manual reconciliation required.', [
                'refund_id' => $refund->id,
                'payment_id' => $payment->id,
                'error_class' => $e::class,
            ]);

            DB::transaction(function () use ($refund, $payment): void {
                $this->lockFinanceScope($refund);
                $locked = Refund::query()->where('tenant_id', $refund->tenant_id)->lockForUpdate()->findOrFail($refund->id);
                if ($locked->status === RefundStatus::PENDING) {
                    $this->writeEvent($locked, 'refund.dispatch_failed');
                    $this->openReconciliation($locked, $payment, 'refund_dispatch_unknown', 'provider_dispatch_uncertain');
                }
            }, 3);
        }

        // Dispatch alone does not confirm the refund. The trusted Payment
        // event pipeline (signed provider webhook or guarded local test
        // confirmation) owns markSucceeded/markFailed.
        return $refund->fresh();
    }

    private function retainDispatchAcknowledgment(Refund $refund, Payment $payment, RefundResult $result): void
    {
        DB::transaction(function () use ($refund, $payment, $result): void {
            $this->lockFinanceScope($refund);
            $locked = Refund::query()->where('tenant_id', $refund->tenant_id)->lockForUpdate()->findOrFail($refund->id);
            if ($locked->status !== RefundStatus::PENDING) {
                return;
            }

            $reference = $result->providerRefundReference;

            // BE-4: an explicit synchronous decline ("success:false" with a
            // definitive failure status) is a verified non-execution — the
            // leg goes FAILED with verified_non_execution_at so the replace
            // or new-refund flows can proceed, instead of a PENDING row that
            // could never execute (audit M1). A missing/ambiguous ack stays
            // an uncertain outcome.
            if (! $result->successful && $result->status === 'failed') {
                $this->recordVerifiedNonExecution($locked, null);

                return;
            }

            // A pending child transaction can be queried without declaring settlement.
            if ((! $result->successful && $result->status !== 'pending')
                || $reference === null || $reference === '' || strlen($reference) > 255) {
                $this->writeEvent($locked, 'refund.dispatch_unconfirmed');
                $this->openReconciliation($locked, $payment, 'refund_dispatch_unknown', 'provider_dispatch_uncertain');

                return;
            }

            $duplicateReference = Refund::query()->where('tenant_id', $locked->tenant_id)
                ->where('payment_id', $payment->id)->where('id', '!=', $locked->id)
                ->where('provider_refund_id', $reference)->exists();
            if ($duplicateReference || ($locked->provider_refund_id !== null && $locked->provider_refund_id !== $reference)) {
                $this->openReconciliation($locked, $payment, 'refund_dispatch_unknown', 'provider_refund_reference_conflict');

                return;
            }

            $locked->update(['provider_refund_id' => $reference]);
            $this->writeEvent($locked, 'refund.dispatched');
            ReconcileRefundWork::dispatch((int) $locked->tenant_id, (int) $locked->id)->afterCommit();
        }, 3);
    }

    public function openReconciliation(Refund $refund, ?Payment $payment, string $kind, string $reason): ReconciliationCase
    {
        if ($payment !== null && (int) $payment->tenant_id !== (int) $refund->tenant_id) {
            $payment = null;
        }

        return $this->container->make(CaseLedger::class)->open('refund', (int) $refund->tenant_id, $kind, 'refund:'.$refund->id, [
            'refund_id' => (int) $refund->id,
            'payment_id' => $payment?->id,
            'payment_intent_id' => $payment?->payment_intent_id,
            'order_id' => (int) $refund->order_id,
            'invoice_id' => $refund->order()->where('tenant_id', $refund->tenant_id)->value('invoice_id'),
            'provider' => $payment?->provider->value,
            'amount' => (string) $refund->amount,
            'currency_id' => (int) $refund->currency_id,
        ], $reason);
    }

    public function settle(Refund $refund, object $actor, ?string $comment = null, ?string $settlementReference = null, ?string $settlementProofPath = null): Refund
    {
        try {
            return $this->settleTransaction($refund, $actor, $comment, $settlementReference, $settlementProofPath);
        } catch (RefundCeilingViolationException) {
            $this->openRefundCeilingCase($refund);

            return $refund;
        }
    }

    private function settleTransaction(Refund $refund, object $actor, ?string $comment, ?string $settlementReference, ?string $settlementProofPath): Refund
    {
        return DB::transaction(function () use ($refund, $actor, $comment, $settlementReference, $settlementProofPath): Refund {
            $this->lockFinanceScope($refund);
            /** @var Refund|null $locked */
            $locked = Refund::where('tenant_id', $refund->tenant_id)->where('id', $refund->id)->lockForUpdate()->first();

            // Re-checked inside the row lock: a second concurrent settle()
            // blocks on lockForUpdate() until the first commits, then sees
            // status already SUCCEEDED and is rejected here — only one wins.
            if (! $locked || $locked->status !== RefundStatus::MANUAL_PENDING) {
                throw new InvalidRefundTransitionException('Only a manual_pending refund can be settled.');
            }

            // BE-4: the ledger must never say more money went back out than
            // the provider actually captured — checked under lock before
            // every transition into SUCCEEDED.
            $this->assertPaymentRefundCeiling($locked);

            $this->writeHistory($locked, RefundStatus::MANUAL_PENDING, RefundStatus::SUCCEEDED, $actor, $comment ?? 'Manually settled.');

            $this->refundRepository->update([
                'status' => RefundStatus::SUCCEEDED,
                'funding_rail' => $locked->funding_rail ?? RefundFundingRail::EXTERNAL,
                'settled_at' => now(),
                'settled_by_type' => $actor->getMorphClass(),
                'settled_by_id' => $actor->getKey(),
                'settlement_reference' => $settlementReference ?? $locked->settlement_reference,
                'settlement_proof_path' => $settlementProofPath ?? $locked->settlement_proof_path,
            ], $locked->id);

            $settled = $locked->fresh();

            $this->writeEvent($settled, 'refund.settled', [
                'settled_by_type' => $actor->getMorphClass(),
                'settled_by_id' => $actor->getKey(),
                'comment' => $comment,
            ]);

            $this->syncCaches($settled->order);
            $this->requestSettledEffects($settled);

            return $settled;
        });
    }

    /**
     * Withdraw an erroneous or no-longer-payable manual refund (BUG-007).
     * Takes the same finance-scope lock as settle()/markSucceeded() and
     * carries the tenant predicate in its row-lock query (BE-1): without
     * them a withdraw raced free of the refund finance pipeline and its
     * lock matched the row across tenants. Row-locked, so a
     * settle()/withdraw() race has exactly one winner — the loser sees a
     * status that is no longer manual_pending and is rejected here.
     */
    public function withdraw(Refund $refund, object $actor, ?string $reason = null): Refund
    {
        return DB::transaction(function () use ($refund, $actor, $reason): Refund {
            $this->lockFinanceScope($refund);
            /** @var Refund|null $locked */
            $locked = Refund::where('tenant_id', $refund->tenant_id)->where('id', $refund->id)->lockForUpdate()->first();

            if (! $locked || $locked->status !== RefundStatus::MANUAL_PENDING) {
                throw new InvalidRefundTransitionException('Only a manual_pending refund can be withdrawn.');
            }

            $this->writeHistory($locked, RefundStatus::MANUAL_PENDING, RefundStatus::FAILED, $actor, $reason ?? 'Withdrawn.');

            $this->refundRepository->update([
                'status' => RefundStatus::FAILED,
                'failure_reason' => $reason,
                'withdrawn_at' => now(),
                'withdrawn_by_type' => $actor->getMorphClass(),
                'withdrawn_by_id' => $actor->getKey(),
                // BE-4: an operator withdrawal IS a verified non-execution —
                // the whole point of withdrawing is to release the reserved
                // headroom, and an unstamped FAILED leg would keep holding
                // it under the new holdsHeadroom() rule forever.
                'verified_non_execution_at' => $locked->verified_non_execution_at ?? now(),
            ], $locked->id);

            $withdrawn = $locked->fresh();

            $this->writeEvent($withdrawn, 'refund.withdrawn', [
                'withdrawn_by_type' => $actor->getMorphClass(),
                'withdrawn_by_id' => $actor->getKey(),
                'reason' => $reason,
            ]);

            // A withdrawn leg is stamped verified_non_execution_at above, so
            // holdsHeadroom() stops counting it — this recomputation is what
            // actually releases the headroom the manual_pending row was
            // reserving.
            $this->syncCaches($withdrawn->order);

            return $withdrawn;
        });
    }

    public function markSucceeded(Refund $refund, ?string $providerRefundId = null, ?object $actor = null): Refund
    {
        try {
            return $this->markSucceededTransaction($refund, $providerRefundId, $actor);
        } catch (RefundCeilingViolationException $violation) {
            // BE-4: the transition was refused — a committed case documents
            // the violation and the refund is left untouched.
            $this->openRefundCeilingCase($refund);

            return $refund;
        }
    }

    private function markSucceededTransaction(Refund $refund, ?string $providerRefundId, ?object $actor): Refund
    {
        return DB::transaction(function () use ($refund, $providerRefundId, $actor): Refund {
            $this->lockFinanceScope($refund);
            /** @var Refund|null $locked */
            $locked = Refund::where('tenant_id', $refund->tenant_id)->where('id', $refund->id)->lockForUpdate()->first();

            if (! $locked || $locked->status !== RefundStatus::PENDING) {
                throw new InvalidRefundTransitionException('Only a pending refund can be marked succeeded.');
            }

            // BE-4: the ledger must never say more money went back out than
            // the provider actually captured — checked under lock before
            // every transition into SUCCEEDED.
            $this->assertPaymentRefundCeiling($locked);

            $this->writeHistory($locked, RefundStatus::PENDING, RefundStatus::SUCCEEDED, $actor, 'Confirmed by payment webhook.');

            $update = ['status' => RefundStatus::SUCCEEDED, 'settled_at' => now(),
                'funding_rail' => $locked->funding_rail ?? RefundFundingRail::EXTERNAL];

            if ($providerRefundId !== null) {
                $update['provider_refund_id'] = $providerRefundId;
            }

            $this->refundRepository->update($update, $locked->id);

            $succeeded = $locked->fresh();

            $this->writeEvent($succeeded, 'refund.succeeded', [
                'provider_refund_id' => $providerRefundId,
            ]);

            $this->syncCaches($succeeded->order);
            $this->container->make(CaseLedger::class)->resolve('refund', (int) $succeeded->tenant_id,
                'refund_dispatch_unknown', 'refund:'.$succeeded->id, 'provider_refund_confirmed');
            $this->requestSourceRecheck($succeeded);
            $this->requestSettledEffects($succeeded);

            return $succeeded;
        });
    }

    /**
     * BE-4: a provider success observed for a leg already reported FAILED
     * and with NO replacement leg — the "failed then succeeded" sequence
     * (audit H1). The leg is adopted: FAILED → SUCCEEDED with history, the
     * full markSucceeded effect set (caches, source recheck, settled-effects
     * outbox) and a reconciliation event on the refund.
     *
     * A FAILED leg that already has a replacement leg must never be adopted
     * here — money would go out twice; that stays the existing
     * provider_refund_outcome_conflict case.
     */
    public function markSucceededFromFailed(Refund $refund, ?string $providerRefundId = null, ?object $actor = null): Refund
    {
        try {
            return $this->markSucceededFromFailedTransaction($refund, $providerRefundId, $actor);
        } catch (RefundCeilingViolationException) {
            $this->openRefundCeilingCase($refund);

            return $refund;
        }
    }

    private function markSucceededFromFailedTransaction(Refund $refund, ?string $providerRefundId, ?object $actor): Refund
    {
        return DB::transaction(function () use ($refund, $providerRefundId, $actor): Refund {
            $this->lockFinanceScope($refund);
            /** @var Refund|null $locked */
            $locked = Refund::where('tenant_id', $refund->tenant_id)->where('id', $refund->id)->lockForUpdate()->first();

            if (! $locked || $locked->status !== RefundStatus::FAILED) {
                throw new InvalidRefundTransitionException('Only a failed refund can adopt a late provider success.');
            }

            $replaced = Refund::query()->where('tenant_id', $locked->tenant_id)
                ->where('retry_of_refund_id', $locked->id)->lockForUpdate()->exists();
            if ($replaced) {
                throw new InvalidRefundTransitionException('A replacement refund already exists for this failed leg.');
            }

            $this->assertPaymentRefundCeiling($locked);

            $this->writeHistory($locked, RefundStatus::FAILED, RefundStatus::SUCCEEDED, $actor, 'Late provider confirmation after a failed report.');

            $update = ['status' => RefundStatus::SUCCEEDED, 'settled_at' => now(),
                'failure_reason' => null,
                'funding_rail' => $locked->funding_rail ?? RefundFundingRail::EXTERNAL];

            if ($providerRefundId !== null) {
                $update['provider_refund_id'] = $providerRefundId;
            }

            $this->refundRepository->update($update, $locked->id);

            $succeeded = $locked->fresh();

            $this->writeEvent($succeeded, 'refund.reconciled_late_success', [
                'provider_refund_id' => $providerRefundId,
            ]);
            $this->writeEvent($succeeded, 'refund.succeeded', [
                'provider_refund_id' => $providerRefundId,
                'late_success_after_failed' => true,
            ]);

            $this->syncCaches($succeeded->order);
            $ledger = $this->container->make(CaseLedger::class);
            $ledger->resolve('refund', (int) $succeeded->tenant_id,
                'refund_dispatch_unknown', 'refund:'.$succeeded->id, 'provider_refund_confirmed');
            $ledger->resolve('refund', (int) $succeeded->tenant_id,
                'refund_source_attention', 'refund:'.$succeeded->id, 'provider_refund_confirmed');
            $this->requestSourceRecheck($succeeded);
            $this->requestSettledEffects($succeeded);

            return $succeeded;
        });
    }

    /**
     * BE-4 integrity guard: under the finance-scope lock, Σ(held refunded on
     * the payment) — SUCCEEDED + PENDING + MANUAL_PENDING + unverified
     * FAILED — must never exceed the captured amount. The only transition
     * that can push the projection up is adopting a late success on a
     * verified-FAILED leg (it stopped holding headroom when it was
     * verified), so its amount is added back explicitly.
     *
     * On violation the transition is refused and a reconciliation case is
     * opened instead of corrupting the ledger — this is a code-level
     * CHECK-equivalent (the DB layer stays engine-portable).
     */
    private function assertPaymentRefundCeiling(Refund $locked): void
    {
        $paymentId = $locked->payment_id;
        if ($paymentId === null) {
            return;
        }

        $payment = Payment::query()->where('tenant_id', $locked->tenant_id)->whereKey($paymentId)->lockForUpdate()->first();
        if ($payment === null) {
            return;
        }

        $held = $this->refundRepository->reservedHeadroom((int) $paymentId);
        if ($locked->status === RefundStatus::FAILED && $locked->verified_non_execution_at !== null) {
            $held = bcadd($held, (string) $locked->amount, 2);
        }

        if (bccomp($held, (string) $payment->amount, 2) <= 0) {
            return;
        }

        throw new RefundCeilingViolationException(sprintf(
            'Refund ceiling exceeded on payment %d: held %s > captured %s (refund %d).',
            (int) $paymentId, $held, (string) $payment->amount, (int) $locked->id,
        ));
    }

    /**
     * BE-4: documents an integrity-ceiling violation in a transaction of its
     * own — the refused transition's transaction has already rolled back, so
     * the case must not be opened inside it.
     */
    private function openRefundCeilingCase(Refund $refund): void
    {
        Log::critical('Refund integrity ceiling exceeded — transition refused and a case was opened.', [
            'refund_id' => $refund->id,
            'payment_id' => $refund->payment_id,
        ]);

        $current = Refund::query()->where('tenant_id', $refund->tenant_id)->find($refund->id);
        if ($current !== null) {
            $this->openReconciliation($current, $current->payment, 'refund_source_attention', 'refund_ceiling_exceeded');
        }
    }

    /**
     * Settle a Wallet-destination refund through the internal path (T092/T093).
     *
     * No external gateway call is made — Refund transitions directly to
     * SUCCEEDED and dispatches RefundSucceeded (after commit) so the Wallet
     * module credits the destination idempotently. Refund remains the
     * authority for status and amount.
     */
    public function settleWalletDestination(Refund $refund): Refund
    {
        if ($refund->funding_rail !== null) {
            return $this->settleAllocatedInternalRefund($refund);
        }

        try {
            return $this->settleWalletDestinationTransaction($refund);
        } catch (RefundCeilingViolationException) {
            $this->openRefundCeilingCase($refund);

            return $refund;
        }
    }

    private function settleWalletDestinationTransaction(Refund $refund): Refund
    {
        return DB::transaction(function () use ($refund): Refund {
            $this->lockFinanceScope($refund);

            /** @var Refund|null $locked */
            $locked = Refund::where('tenant_id', $refund->tenant_id)->where('id', $refund->id)->lockForUpdate()->first();

            if (! $locked || $locked->status === RefundStatus::SUCCEEDED) {
                return $locked ?? $refund; // idempotent
            }

            if (! in_array($locked->status, [RefundStatus::MANUAL_PENDING, RefundStatus::PENDING], true)) {
                throw new InvalidRefundTransitionException('Only a pending/manual-pending Wallet refund can be settled.');
            }

            $this->assertPaymentRefundCeiling($locked);

            $this->writeHistory($locked, $locked->status, RefundStatus::SUCCEEDED, null, 'Wallet store-credit destination settled internally.');

            $this->refundRepository->update([
                'status' => RefundStatus::SUCCEEDED,
                'settled_at' => now(),
            ], $locked->id);

            $succeeded = $locked->fresh();

            $this->writeEvent($succeeded, 'refund.succeeded', ['destination' => 'wallet']);
            $this->syncCaches($succeeded->order);

            $this->requestSettledEffects($succeeded);

            return $succeeded;
        });
    }

    public function markFailed(Refund $refund, ?string $failureReason = null, ?object $actor = null): Refund
    {
        return DB::transaction(function () use ($refund, $failureReason, $actor): Refund {
            $this->lockFinanceScope($refund);
            /** @var Refund|null $locked */
            $locked = Refund::where('tenant_id', $refund->tenant_id)->where('id', $refund->id)->lockForUpdate()->first();

            if (! $locked || $locked->status !== RefundStatus::PENDING) {
                throw new InvalidRefundTransitionException('Only a pending refund can be marked failed.');
            }

            $this->writeHistory($locked, RefundStatus::PENDING, RefundStatus::FAILED, $actor, $failureReason);

            $this->refundRepository->update([
                'status' => RefundStatus::FAILED,
                'failure_reason' => $failureReason,
            ], $locked->id);

            $failed = $locked->fresh();

            $this->writeEvent($failed, 'refund.failed', [
                'failure_reason' => $failureReason,
            ]);

            $this->syncCaches($failed->order);
            if ($failed->dispatch_started_at !== null || $failed->provider_refund_id !== null) {
                $this->container->make(CaseLedger::class)->resolve('refund', (int) $failed->tenant_id,
                    'refund_dispatch_unknown', 'refund:'.$failed->id, 'provider_refund_failed');
                $this->openReconciliation($failed, $failed->payment, 'refund_source_attention', 'provider_refund_failed');
                $this->requestSourceRecheck($failed);
            }

            return $failed;
        });
    }

    private function requestSourceRecheck(Refund $refund): void
    {
        $command = $refund->command()->where('tenant_id', $refund->tenant_id)->where('order_id', $refund->order_id)->first();
        if ($command?->source_id === null) {
            return;
        }

        match ($command->source_type) {
            'return' => $this->container->make(ReturnServiceInterface::class)->requestRefundRecheck(
                (int) $refund->tenant_id, (int) $refund->order_id, (int) $command->source_id,
            ),
            'order_quantity_reduction' => $this->container->make(OrderQuantityReductionServiceInterface::class)->requestRefundRecheck(
                (int) $refund->tenant_id, (int) $refund->order_id, (int) $command->source_id,
            ),
            default => null,
        };
    }

    /**
     * BE-4: gateway refund inquiry (audit M1/M2). Asks the provider whether
     * this PENDING online leg actually executed.
     *
     * @return string 'settled' | 'verified_not_executed' | 'unknown'
     */
    public function inquirePendingRefund(Refund $refund): string
    {
        $locked = Refund::query()->where('tenant_id', $refund->tenant_id)->find($refund->id);
        if ($locked === null || $locked->status !== RefundStatus::PENDING
            || ($locked->funding_rail !== null && $locked->funding_rail !== RefundFundingRail::EXTERNAL)
            || $locked->destination !== RefundDestination::ORIGINAL_PAYMENT) {
            return 'unknown';
        }

        $payment = $locked->payment()->where('tenant_id', $locked->tenant_id)->first();
        if ($payment === null || $payment->provider_transaction_id === null || $payment->provider_transaction_id === ''
            || $this->gatewayKindFor($payment) !== GatewayKind::ONLINE) {
            return 'unknown';
        }

        $gateway = PaymentGateway::query()->where('tenant_id', $payment->tenant_id)
            ->where('provider', PaymentGatewayProviderCode::tryFromWire($payment->provider->value)?->value ?? 0)
            ->first();
        if ($gateway === null) {
            return 'unknown';
        }

        $driver = $this->container->make("payment-gateway.{$payment->provider->value}");
        try {
            $observation = $driver->lookupRefund(
                $gateway,
                (string) $payment->provider_transaction_id,
                $locked->provider_refund_id,
                $this->toCents((string) $locked->amount),
            );
        } catch (Throwable $error) {
            Log::warning('Refund inquiry failed — treated as unknown.', [
                'refund_id' => $locked->id,
                'payment_id' => $payment->id,
                'error_class' => $error::class,
            ]);

            return 'unknown';
        }

        if ($observation === null || ! in_array($observation['status'] ?? null, ['executed', 'not_executed'], true)) {
            $this->writeEvent($locked, 'refund.inquiry_unknown', [
                'provider' => $payment->provider->value,
            ]);

            return 'unknown';
        }

        if ($observation['status'] === 'executed') {
            $this->markSucceeded($locked, is_string($observation['provider_refund_id'] ?? null) && $observation['provider_refund_id'] !== ''
                ? $observation['provider_refund_id'] : $locked->provider_refund_id);
        } else {
            $this->recordVerifiedNonExecution($locked, is_string($observation['provider_refund_id'] ?? null) && $observation['provider_refund_id'] !== ''
                ? $observation['provider_refund_id'] : $locked->provider_refund_id);
        }

        // Re-read: an integrity-ceiling refusal (BE-4) leaves the row in its
        // previous status — that outcome is "unknown", not "settled".
        $refreshed = Refund::query()->where('tenant_id', $locked->tenant_id)->find($locked->id);
        if ($refreshed?->status === RefundStatus::SUCCEEDED) {
            return 'settled';
        }
        if ($refreshed?->status === RefundStatus::FAILED && $refreshed->verified_non_execution_at !== null) {
            return 'verified_not_executed';
        }

        return 'unknown';
    }

    /**
     * BE-4: the tenant "verify" action for a stuck PENDING online leg. Only
     * legs at least two minutes past their dispatch (or creation) are
     * eligible — a fresh leg may still be mid-flight at the provider.
     */
    public function verifyRefundWithGateway(Refund $refund, ?object $actor = null): Refund
    {
        $locked = Refund::query()->where('tenant_id', $refund->tenant_id)->findOrFail($refund->id);
        if ($locked->status !== RefundStatus::PENDING) {
            throw new InvalidRefundTransitionException(__('refund::app.refunds.verify-not-pending'));
        }
        if (($locked->funding_rail !== null && $locked->funding_rail !== RefundFundingRail::EXTERNAL)
            || $locked->destination !== RefundDestination::ORIGINAL_PAYMENT) {
            throw new InvalidRefundTransitionException(__('refund::app.refunds.verify-not-online'));
        }

        $dispatchedAt = $locked->dispatch_started_at ?? $locked->created_at;
        if ($dispatchedAt === null || $dispatchedAt->gt(now()->subMinutes(2))) {
            throw new InvalidRefundTransitionException(__('refund::app.refunds.verify-too-soon'));
        }

        $outcome = $this->inquirePendingRefund($locked);
        if ($outcome === 'unknown') {
            return $locked->refresh();
        }

        return Refund::query()->where('tenant_id', $refund->tenant_id)->findOrFail($refund->id);
    }

    /**
     * BE-4: how many provider inquiries already came back unknown for this
     * refund (the maintenance sweep records one event per unknown answer).
     */
    public function unknownInquiryAttempts(Refund $refund): int
    {
        return RefundEvent::query()->where('tenant_id', $refund->tenant_id)
            ->where('refund_id', $refund->id)->where('event_type', 'refund.inquiry_unknown')->count();
    }

    public function recordVerifiedNonExecution(Refund $refund, ?string $providerRefundId): bool
    {
        return DB::transaction(function () use ($refund, $providerRefundId): bool {
            $this->lockFinanceScope($refund);
            $locked = Refund::query()->where('tenant_id', $refund->tenant_id)->lockForUpdate()->findOrFail($refund->id);
            if ($locked->status === RefundStatus::PENDING) {
                $locked = $this->markFailed($locked, 'Verified provider non-execution.');
            }
            if ($locked->status !== RefundStatus::FAILED) {
                return false;
            }

            $locked->update([
                'provider_refund_id' => $providerRefundId ?? $locked->provider_refund_id,
                'verified_non_execution_at' => $locked->verified_non_execution_at ?? now(),
            ]);
            $eligible = $this->replacementTerms($locked) !== null;
            $reason = $eligible ? 'refund_rejected_final' : 'refund_replacement_unavailable';
            $case = $this->openReconciliation($locked, $locked->payment, 'refund_source_attention', $reason);
            if ($case->reason !== $reason) {
                $this->container->make(CaseLedger::class)->finish($case, new CaseCheckResult('needs_review', $reason), $case->revision);
            }

            return $eligible;
        }, 3);
    }

    public function replaceFailedLeg(Refund $refund): ?Refund
    {
        return DB::transaction(function () use ($refund): ?Refund {
            $this->lockFinanceScope($refund);
            $original = Refund::query()->where('tenant_id', $refund->tenant_id)->lockForUpdate()->findOrFail($refund->id);
            $existing = Refund::query()->where('tenant_id', $original->tenant_id)
                ->where('order_id', $original->order_id)->where('retry_of_refund_id', $original->id)->first();
            if ($existing !== null) {
                return $existing;
            }

            $terms = $this->replacementTerms($original);
            if ($terms === null) {
                return null;
            }

            if ($terms['order']->is_gift_card_purchase) {
                try {
                    $this->container->make(GiftCardPurchaseInterface::class)
                        ->authorizeRefundRetry($terms['order'], $original);
                } catch (InvalidRefundTransitionException) {
                    return null;
                }
            }

            $replacement = $this->refundRepository->create([
                'tenant_id' => $original->tenant_id,
                'order_id' => $original->order_id,
                'payment_id' => $original->payment_id,
                'refund_command_id' => $original->refund_command_id,
                'retry_of_refund_id' => $original->id,
                'dispatch_binding_fingerprint' => $original->dispatch_binding_fingerprint,
                'amount' => $original->amount,
                'shipping_amount' => $original->shipping_amount,
                'currency_id' => $original->currency_id,
                'funding_rail' => RefundFundingRail::EXTERNAL,
                'destination' => RefundDestination::ORIGINAL_PAYMENT,
                'status' => RefundStatus::PENDING,
                'reason' => $original->reason,
            ]);
            foreach ($terms['items'] as $item) {
                $replacement->items()->create($item->only(['order_item_id', 'quantity', 'amount', 'tax_amount']));
            }

            $this->writeHistory($replacement, null, RefundStatus::PENDING, null, 'Replacement for a verified non-executed refund.');
            $this->writeEvent($replacement, 'refund.replacement_allocated', ['original_refund_id' => $original->id]);
            $this->syncCaches($terms['order']);
            $this->requestSourceRecheck($replacement);

            return $replacement;
        }, 3);
    }

    public function canReplaceFailedLeg(Refund $refund): bool
    {
        return DB::transaction(function () use ($refund): bool {
            $this->lockFinanceScope($refund);
            $locked = Refund::query()->where('tenant_id', $refund->tenant_id)->lockForUpdate()->findOrFail($refund->id);

            return $this->replacementTerms($locked) !== null;
        }, 3);
    }

    private function replacementTerms(Refund $original): ?array
    {
        if ($original->status !== RefundStatus::FAILED || $original->verified_non_execution_at === null
            || $original->retry_of_refund_id !== null || $original->dispatch_started_at === null
            || $original->dispatch_binding_fingerprint === null || $original->funding_rail !== RefundFundingRail::EXTERNAL
            || $original->destination !== RefundDestination::ORIGINAL_PAYMENT || $original->withdrawn_at !== null
            || bccomp((string) $original->amount, '0.00', 2) <= 0
            || Refund::query()->where('tenant_id', $original->tenant_id)->where('retry_of_refund_id', $original->id)->exists()) {
            return null;
        }

        $order = Order::query()->where('tenant_id', $original->tenant_id)->whereKey($original->order_id)
            ->lockForUpdate()->first();
        $command = $original->command()->where('tenant_id', $original->tenant_id)->where('order_id', $original->order_id)->first();
        if ($order === null || $command === null || ! $this->sourceIsOpen($order, $command)) {
            return null;
        }

        $payment = $this->paymentsForOrderQuery($order)->whereKey($original->payment_id)
            ->whereIn('status', [PaymentStatusCode::PAID->value, PaymentStatusCode::PARTIAL_REFUND->value])
            ->lockForUpdate()->first();
        if ($payment === null || (int) $payment->currency_id !== (int) $original->currency_id
            || $this->gatewayKindFor($payment) !== GatewayKind::ONLINE
            || bccomp((string) $original->amount, $this->orderHeadroom($order), 2) > 0) {
            return null;
        }
        $gateway = PaymentGateway::query()->where('tenant_id', $original->tenant_id)
            ->where('provider', PaymentGatewayProviderCode::tryFromWire($payment->provider->value)?->value ?? 0)->first();
        if ($gateway === null || ! hash_equals($original->dispatch_binding_fingerprint, ProviderBinding::fingerprint($gateway))) {
            return null;
        }

        try {
            $rails = collect($this->fundingRails($order, collect([$payment])));
        } catch (InvalidRefundTransitionException) {
            return null;
        }
        $capacity = $rails->firstWhere('rail', RefundFundingRail::EXTERNAL)['capacity'] ?? '0.00';
        if (bccomp((string) $original->amount, $capacity, 2) > 0
            || bccomp((string) $original->shipping_amount, $this->refundableShipping($order), 2) > 0) {
            return null;
        }

        $items = $original->items()->orderBy('order_item_id')->get();
        try {
            $balances = collect($this->refundableBalanceForLines($order, $items->map(static fn (RefundItem $item): array => [
                'order_item_id' => (int) $item->order_item_id,
                'quantity' => 0,
            ])->all(), lockForUpdate: true)['lines'])->keyBy(static fn (array $line): int => (int) $line['order_item']->id);
        } catch (InvalidRefundLineException) {
            return null;
        }
        $total = (string) $original->shipping_amount;
        foreach ($items as $item) {
            $line = $balances->get((int) $item->order_item_id);
            $gross = bcadd((string) $item->amount, (string) $item->tax_amount, 2);
            if ($line === null || ! $this->hasReplacementLineHeadroom($order, $item, $line, $gross)) {
                return null;
            }
            $total = bcadd($total, $gross, 2);
        }

        return bccomp($total, (string) $original->amount, 2) === 0 ? ['order' => $order, 'items' => $items] : null;
    }

    private function hasReplacementLineHeadroom(Order $order, RefundItem $item, array $line, string $gross): bool
    {
        $orderItem = $line['order_item'];
        $reservedQuantity = RefundItem::query()->where('order_item_id', $item->order_item_id)
            ->whereHas('refund', fn (Builder $refund) => $refund->where('tenant_id', $order->tenant_id)
                ->where('order_id', $order->id)->holdsHeadroom())->sum('quantity');
        $taxBasis = $line['paid_tax_numerator'] ?? bcmul((string) $orderItem->tax_amount, (string) $orderItem->quantity, 2);
        $availableTax = bcsub($taxBasis, $line['prior_tax'], 2);

        return bccomp($gross, $line['balance'], 2) <= 0
            && bccomp((string) $item->tax_amount, $availableTax, 2) <= 0
            && (int) $item->quantity <= (int) $orderItem->quantity - max((int) $reservedQuantity, (int) $orderItem->refunded_qty);
    }

    private function sourceIsOpen(Order $order, RefundCommand $command): bool
    {
        $tenantId = (int) $order->tenant_id;
        $orderId = (int) $order->id;
        $sourceId = (int) $command->source_id;

        return match ($command->source_type) {
            null => $command->source_id === null,
            'order_cancellation' => $sourceId === $orderId && $order->status === OrderStatus::CANCELLED,
            'return' => $this->container->make(ReturnServiceInterface::class)->canRecoverRefund($tenantId, $orderId, $sourceId),
            'order_quantity_reduction' => $this->container->make(OrderQuantityReductionServiceInterface::class)
                ->canRecoverRefund($tenantId, $orderId, $sourceId),
            default => false,
        };
    }

    private function settleAllocatedInternalRefund(Refund $refund): Refund
    {
        try {
            return $this->postAllocatedInternalRefund($refund);
        } catch (GiftCardRefundSettlementException $failure) {
            DB::transaction(function () use ($refund, $failure): void {
                $this->lockFinanceScope($refund);
                $pending = Refund::query()->where('tenant_id', $refund->tenant_id)->lockForUpdate()->find($refund->id);
                if ($pending?->status === RefundStatus::PENDING) {
                    if ($pending->failure_reason !== $failure->reason) {
                        $pending->update(['failure_reason' => $failure->reason]);
                        $this->writeEvent($pending, 'refund.gift_card_exception', ['reason' => $failure->reason]);
                    }
                    $this->openReconciliation($pending, null, 'gift_card_refund_unsettled', $failure->reason);
                }
            }, 3);

            throw $failure;
        } catch (\DomainException|WalletException $failure) {
            if ($refund->funding_rail === RefundFundingRail::WALLET || $refund->destination === RefundDestination::WALLET) {
                $this->container->make(WalletRefundInterface::class)->recordSettlementFailure(
                    (int) $refund->tenant_id, (int) $refund->order?->user_id, (int) $refund->currency_id,
                    (int) $refund->order_id, (int) $refund->id, $failure->getMessage() ?: $failure::class,
                );
            }
            throw $failure;
        }
    }

    private function postAllocatedInternalRefund(Refund $refund): Refund
    {
        return DB::transaction(function () use ($refund): Refund {
            $this->lockFinanceScope($refund);
            $locked = Refund::query()->where('tenant_id', $refund->tenant_id)->lockForUpdate()->findOrFail($refund->id);
            if ($locked->status !== RefundStatus::PENDING) {
                return $locked;
            }

            $order = $locked->order;
            if ($locked->funding_rail === RefundFundingRail::WALLET || $locked->destination === RefundDestination::WALLET) {
                $entryPublicId = $this->container->make(WalletRefundInterface::class)->settleAllocatedRefund(
                    (int) $locked->tenant_id,
                    (int) $order->id,
                    (int) $order->user_id,
                    (int) $locked->currency_id,
                    (int) $locked->id,
                    (string) $locked->amount,
                    $locked->funding_rail === RefundFundingRail::WALLET,
                    $locked->items()->orderBy('order_item_id')->get()->mapWithKeys(fn ($line): array => [
                        (int) $line->order_item_id => bcadd($line->amount, $line->tax_amount, 2),
                    ])->all(),
                    (string) ($locked->shipping_amount ?? '0.00'),
                );
                $locked->update(['wallet_ledger_public_id' => $entryPublicId]);
            } elseif ($locked->funding_rail === RefundFundingRail::GIFT_CARD) {
                $this->container->make(GiftCardServiceInterface::class)->restoreRefund(
                    (int) $locked->tenant_id, (int) $order->id, (int) $locked->id, (string) $locked->amount,
                );
                $locked->update(['failure_reason' => null]);
                $this->container->make(CaseLedger::class)->resolve('refund', (int) $locked->tenant_id,
                    'gift_card_refund_unsettled', 'refund:'.$locked->id, 'gift_card_refund_restored');
            } else {
                throw new InvalidRefundTransitionException('This refund cannot settle internally.');
            }

            return $this->markSucceeded($locked);
        }, 3);
    }

    private function lockFinanceScope(Refund $refund): void
    {
        DB::table('tenants')->where('id', $refund->tenant_id)->lockForUpdate()->first();
    }

    private function requestSettledEffects(Refund $refund): void
    {
        $refund->update(['effects_requested_at' => now()]);
        ReconcileRefundWork::dispatch((int) $refund->tenant_id, (int) $refund->id)->afterCommit();
    }

    /**
     * Publish the post-settlement effects (RefundSucceeded listeners +
     * commission clawback) exactly once, stamping effects_published_at when
     * the dispatch succeeds.
     *
     * BE-1: the publication loop is bounded. Attempts are counted on
     * refunds.effects_attempts with exponential backoff from
     * refunds.effects_last_attempt_at, so a persistently failing sync effect
     * (loyalty recomputation, commission clawback) no longer re-queues the
     * whole event every sweep forever. Once the cap
     * (config('refund.effects_publish_max_attempts'), default 10) is
     * reached, publication stops and a refund_event_review reconciliation
     * case is opened as the dead letter (idempotent — the ledger dedupes on
     * tenant/kind/subject).
     */
    public function publishSettledEffects(Refund $refund): void
    {
        $refund = Refund::query()->where('tenant_id', $refund->tenant_id)->findOrFail($refund->id);
        if ($refund->status !== RefundStatus::SUCCEEDED || $refund->effects_requested_at === null
            || $refund->effects_published_at !== null) {
            return;
        }

        $attempts = (int) $refund->effects_attempts;
        $cap = max(1, (int) config('refund.effects_publish_max_attempts', 10));

        if ($attempts >= $cap) {
            // Subject keys are [a-z0-9:]+ — colon segments, no hyphens.
            $this->container->make(CaseLedger::class)->open('refund', (int) $refund->tenant_id,
                'refund_event_review', 'refund:effects:'.$refund->id, [
                    'refund_id' => (int) $refund->id,
                    'order_id' => (int) $refund->order_id,
                    'amount' => (string) $refund->amount,
                    'currency_id' => (int) $refund->currency_id,
                ], 'refund_effects_dead_letter');

            return;
        }

        // Exponential backoff from the last attempt: 10, 20, 40 ... minutes,
        // plateauing at 6 hours — the sweep runs every five minutes, so the
        // backoff is what spaces the retries.
        if ($refund->effects_last_attempt_at !== null
            && $refund->effects_last_attempt_at->gt(now()->subMinutes(min(5 * 2 ** max(0, $attempts), 360)))) {
            return;
        }

        $refund->update([
            'effects_attempts' => $attempts + 1,
            'effects_last_attempt_at' => now(),
        ]);

        RefundSucceeded::dispatch($refund);
        $this->attemptCommissionClawback($refund);
        $refund->update(['effects_published_at' => now()]);
    }

    public function permitsSourceAbandonment(int $tenantId, int $orderId, string $sourceType, int $sourceId): bool
    {
        $commands = RefundCommand::query()->where('tenant_id', $tenantId)->where('order_id', $orderId)
            ->where('source_type', $sourceType)->where('source_id', $sourceId)->get()->modelKeys();
        $refunds = Refund::query()->where('tenant_id', $tenantId)->where('order_id', $orderId)
            ->whereIn('refund_command_id', $commands)->get();

        foreach ($refunds as $refund) {
            if ($refund->status !== RefundStatus::FAILED) {
                return false;
            }
            if ($refund->dispatch_started_at !== null && ! RefundEvent::query()->where('tenant_id', $tenantId)
                ->where('refund_id', $refund->id)->where('event_type', 'refund.failed')->exists()) {
                return false;
            }
        }

        return true;
    }

    public function validateAmount(Order $order, string $amount): void
    {
        $orderItems = OrderItem::where('order_id', $order->id)
            ->where('tenant_id', $order->tenant_id)
            ->get(['id']);

        $lines = $orderItems->map(static fn (OrderItem $item): array => ['order_item_id' => $item->id])->all();

        $balances = $this->refundableBalanceForLines($order, $lines);
        $paymentHeadroom = $this->totalHeadroom($order);
        $orderHeadroom = $this->orderHeadroom($order);

        // The true ceiling is whichever is tightest: what the ledger still
        // owes back on the lines, what the (possibly invoice-shared) payments
        // can still absorb, or what this order itself may still release.
        $available = $balances['total_balance'];

        foreach ([$paymentHeadroom, $orderHeadroom] as $ceiling) {
            if (bccomp($ceiling, $available, 2) < 0) {
                $available = $ceiling;
            }
        }

        if (bccomp($amount, $available, 2) > 0) {
            throw new RefundAmountExceededException(
                requested: $amount,
                available: $available,
            );
        }
    }

    /**
     * Sum of availableHeadroom() across every payment that funded this order
     * — its own order_id-linked rows plus its parent invoice's payments.
     */
    private function totalHeadroom(Order $order): string
    {
        $payments = $this->paymentsForOrderQuery($order)
            ->whereIn('status', [PaymentStatusCode::PAID->value, PaymentStatusCode::PARTIAL_REFUND->value, PaymentStatusCode::REFUNDED->value])
            ->get();

        $total = '0.00';

        foreach ($this->fundingRails($order, $payments) as $rail) {
            $total = bcadd($total, $rail['capacity'], 2);
        }

        return $total;
    }

    // ------------------------------------------------------------------
    // Cache synchronization
    // ------------------------------------------------------------------

    /**
     * Recomputes every derived refund-related cache from the refunds +
     * refund_items ledger. This — not PaymentService::transitionToRefunded()
     * — is the authority for payments.status/refunded_amount and
     * orders.payment_status/refunded_total once Refund owns the webhook
     * routing (T014): transitionToRefunded() infers full-vs-partial from a
     * single webhook payload, while this recomputes from the full ledger on
     * every Refund-owned transition, so it always wins when both could run
     * for the same event.
     *
     * Only SUCCEEDED refunds count toward these caches. Pending and
     * manual_pending refunds already reserve headroom via
     * RefundRepository::reservedHeadroom() — they are "in flight", not yet
     * "completed", and must not be double-counted here.
     */
    public function syncCaches(Order $order): void
    {
        $this->syncPaymentCaches($order);
        $this->syncOrderItemCaches($order);
        $this->syncOrderCaches($order);
    }

    /**
     * payments.refunded_amount / payments.status are recomputed from ALL
     * succeeded refunds on each payment — not just this order's. On a
     * 079-multi-vendor-checkout invoice payment the same row funds N sibling
     * orders, so the payment only becomes REFUNDED once the succeeded total
     * across every sibling reaches payment.amount; until then it is
     * PARTIAL_REFUND even if this particular order is fully refunded.
     */
    private function syncPaymentCaches(Order $order): void
    {
        $payments = $this->paymentsForOrderQuery($order)->get();

        if ($payments->isEmpty()) {
            return;
        }

        // One grouped aggregate for the whole payment set instead of a query
        // per payment — syncCaches() runs on every transition. Deliberately
        // NOT filtered by order_id: sibling orders' refunds on a shared
        // invoice payment must count toward the same cache.
        $succeededByPayment = Refund::whereIn('payment_id', $payments->pluck('id'))
            ->where('status', RefundStatus::SUCCEEDED)
            ->get(['payment_id', 'amount'])
            ->groupBy('payment_id')
            ->map(static function ($rows): string {
                $total = '0.00';

                foreach ($rows as $row) {
                    $total = bcadd($total, (string) $row->amount, 2);
                }

                return $total;
            });

        foreach ($payments as $payment) {
            $succeeded = $succeededByPayment->get($payment->id, '0.00');

            // Nothing refunded and nothing previously cached — skip the write.
            if (bccomp($succeeded, '0', 2) === 0
                && bccomp((string) ($payment->refunded_amount ?? '0'), '0', 2) === 0) {
                continue;
            }

            $update = ['refunded_amount' => $succeeded];

            if (bccomp($succeeded, '0', 2) > 0) {
                $update['refunded_at'] = $payment->refunded_at ?? now();
                $update['status'] = bccomp($succeeded, (string) $payment->amount, 2) >= 0
                    ? PaymentStatusCode::REFUNDED->value
                    : PaymentStatusCode::PARTIAL_REFUND->value;
            }

            // Query-builder update — bypasses Eloquent mass-assignment
            // guarding so this cache write never needs Payment's own
            // $fillable touched from outside its module.
            Payment::where('id', $payment->id)->update($update);
        }
    }

    private function syncOrderItemCaches(Order $order): void
    {
        $orderItems = OrderItem::where('order_id', $order->id)->get();

        $succeededItems = RefundItem::whereHas('refund', function ($q) use ($order): void {
            $q->where('order_id', $order->id)->where('status', RefundStatus::SUCCEEDED);
        })->get(['order_item_id', 'amount', 'tax_amount', 'quantity']);

        $byOrderItem = [];

        foreach ($succeededItems as $refundItem) {
            $id = (int) $refundItem->order_item_id;
            $share = bcadd((string) $refundItem->amount, (string) $refundItem->tax_amount, 2);

            $byOrderItem[$id]['amount'] = bcadd($byOrderItem[$id]['amount'] ?? '0.00', $share, 2);
            $byOrderItem[$id]['qty'] = ($byOrderItem[$id]['qty'] ?? 0) + (int) $refundItem->quantity;
        }

        foreach ($orderItems as $item) {
            $entry = $byOrderItem[$item->id] ?? ['amount' => '0.00', 'qty' => 0];

            // Skip lines whose cache already agrees with the ledger — most
            // lines of a big order are untouched by any given refund.
            if (bccomp($entry['amount'], (string) ($item->refunded_amount ?? '0'), 2) === 0
                && $entry['qty'] === (int) $item->refunded_qty) {
                continue;
            }

            // Query-builder update — order_items.refunded_amount/refunded_qty
            // are Refund-owned cache columns (T034); OrderItem's own
            // $fillable in Modules/Order is intentionally left untouched.
            OrderItem::where('id', $item->id)->update([
                'refunded_amount' => $entry['amount'],
                'refunded_qty' => $entry['qty'],
            ]);
        }
    }

    public function settledTotalForOrder(Order $order): string
    {
        return $this->refundRepository->settledTotalForOrder((int) $order->tenant_id, (int) $order->id);
    }

    private function syncOrderCaches(Order $order): void
    {
        $refundedTotal = $this->settledTotalForOrder($order);

        $update = ['refunded_total' => $refundedTotal];

        if (bccomp($refundedTotal, '0', 2) > 0) {
            $update['payment_status'] = bccomp($refundedTotal, (string) $order->grand_total, 2) >= 0
                ? PaymentStatusCode::REFUNDED->value
                : PaymentStatusCode::PARTIAL_REFUND->value;
        }

        // Query-builder update — orders.refunded_total is a Refund-owned
        // cache column (T034); Order's own $fillable is left untouched.
        Order::where('id', $order->id)->update($update);
    }

    // ------------------------------------------------------------------
    // Lazy ports (REQ-052-005) — Wallet/Commission have no implementation
    // yet; resolving their unbound container keys must degrade silently.
    // ------------------------------------------------------------------

    private function attemptCommissionClawback(Refund $refund): void
    {
        try {
            $commission = $this->container->make('commission.refund-clawback');
            $commission->handle($refund);
        } catch (BindingResolutionException) {
            Log::info('Refund settled without a Commission clawback — port not bound.', [
                'refund_id' => $refund->id,
            ]);
        }
    }

    // ------------------------------------------------------------------
    // History / event writers
    // ------------------------------------------------------------------

    /**
     * Every transition writes RefundStatusHistory before any downstream
     * effect (REQ-052-004) — callers invoke this first, then persist the
     * status change.
     */
    private function writeHistory(Refund $refund, ?RefundStatus $from, RefundStatus $to, ?object $actor, ?string $comment = null): void
    {
        RefundStatusHistory::create([
            'refund_id' => $refund->id,
            'tenant_id' => $refund->tenant_id,
            'from_status' => $from?->value,
            'to_status' => $to->value,
            'comment' => $comment,
            'changed_by_type' => $actor?->getMorphClass(),
            'changed_by_id' => $actor?->getKey(),
            'created_at' => now(),
        ]);
    }

    private function transitionStatus(Refund $refund, RefundStatus $to, ?object $actor, ?string $comment = null): Refund
    {
        $this->writeHistory($refund, $refund->status, $to, $actor, $comment);

        $this->refundRepository->update(['status' => $to], $refund->id);

        return $refund->fresh();
    }

    private function writeEvent(Refund $refund, string $eventType, array $payload = []): void
    {
        RefundEvent::create([
            'tenant_id' => $refund->tenant_id,
            'refund_id' => $refund->id,
            'event_type' => $eventType,
            'payload' => $payload,
            'created_at' => now(),
        ]);
    }

    private function toCents(string $amount): int
    {
        return (int) bcmul($amount, '100', 0);
    }

    // ------------------------------------------------------------------
    // List / find delegation
    // ------------------------------------------------------------------

    public function findPendingByPayment(int $tenantId, int $paymentId, string $providerRefundId): ?Refund
    {
        return $this->refundRepository->findPendingByPayment($tenantId, $paymentId, $providerRefundId);
    }

    public function findLateSuccessCandidate(int $tenantId, int $paymentId, string $providerRefundId): ?Refund
    {
        return $this->refundRepository->findLateSuccessCandidateByPayment($tenantId, $paymentId, $providerRefundId);
    }

    public function list(int $tenantId, array $filters = [], int $perPage = 15): LengthAwarePaginator
    {
        return $this->refundRepository->list($tenantId, $filters, $perPage);
    }

    public function findForTenant(int $tenantId, int $refundId): ?Refund
    {
        return $this->refundRepository->findById($refundId, $tenantId);
    }

    public function findForVendor(int $vendorId, int $tenantId, int $refundId): ?Refund
    {
        $refund = $this->refundRepository->findForVendor($vendorId, $tenantId, $refundId);

        // Vendor-owned lines only — never a competitor's lines on the same
        // multi-vendor refund header.
        return $refund === null
            ? null
            : $this->refundRepository->loadVendorItems($refund, $vendorId, $tenantId);
    }

    public function listForVendor(int $vendorId, int $tenantId, array $filters = [], int $perPage = 15): LengthAwarePaginator
    {
        $paginator = $this->refundRepository->listForVendor($vendorId, $tenantId, $filters, $perPage);

        // Same vendor-owned-lines-only eager load `findForVendor()` applies,
        // so `vendor_amount` is populated on list rows too, not just on show.
        // Loaded for the whole page in one query rather than per row: the
        // previous `each(loadVendorItems)` cost one `refund_items` query per
        // refund (16 queries for a 15-row page instead of 2).
        $this->refundRepository->loadVendorItemsForCollection(
            $paginator->getCollection(),
            $vendorId,
            $tenantId,
        );

        return $paginator;
    }

    public function findForUser(int $userId, int $tenantId, int $refundId): ?Refund
    {
        return $this->refundRepository->findForUser($userId, $tenantId, $refundId);
    }

    public function listForUser(int $userId, int $tenantId, array $filters = [], int $perPage = 15): LengthAwarePaginator
    {
        return $this->refundRepository->listForUser($userId, $tenantId, $filters, $perPage);
    }

    public function findGlobal(int $refundId): ?Refund
    {
        return $this->refundRepository->findGlobal($refundId);
    }

    public function listGlobal(array $filters = [], int $perPage = 15): LengthAwarePaginator
    {
        return $this->refundRepository->listGlobal($filters, $perPage);
    }
}
