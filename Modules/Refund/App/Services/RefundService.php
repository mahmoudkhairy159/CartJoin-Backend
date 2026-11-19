<?php

declare(strict_types=1);

namespace Modules\Refund\App\Services;

use Illuminate\Contracts\Container\BindingResolutionException;
use Illuminate\Contracts\Container\Container;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Modules\GiftCard\App\Contracts\GiftCardServiceInterface;
use Modules\Order\App\Contracts\PaidOrderItemBasisInterface;
use Modules\Order\App\Enums\PaymentStatusCode;
use Modules\Order\App\Models\Order;
use Modules\Order\App\Models\OrderItem;
use Modules\Payment\App\Enums\GatewayKind;
use Modules\Payment\App\Enums\PaymentGatewayProviderCode;
use Modules\Payment\App\Models\Payment;
use Modules\Payment\App\Models\PaymentGateway;
use Modules\Refund\App\Contracts\RefundServiceInterface;
use Modules\Refund\App\Enums\RefundDestination;
use Modules\Refund\App\Enums\RefundStatus;
use Modules\Refund\App\Events\RefundSucceeded;
use Modules\Refund\App\Exceptions\InvalidRefundLineException;
use Modules\Refund\App\Exceptions\InvalidRefundTransitionException;
use Modules\Refund\App\Exceptions\RefundAmountExceededException;
use Modules\Refund\App\Models\Refund;
use Modules\Refund\App\Models\RefundCommand;
use Modules\Refund\App\Models\RefundEvent;
use Modules\Refund\App\Models\RefundItem;
use Modules\Refund\App\Models\RefundStatusHistory;
use Modules\Refund\App\Repositories\RefundRepository;
use Throwable;

class RefundService implements RefundServiceInterface
{
    public function __construct(
        protected readonly RefundRepository $refundRepository,
        protected readonly Container $container,
    ) {}

    // ------------------------------------------------------------------
    // Allocation engine (REQ-052-006, REQ-052-007, REQ-052-008)
    // ------------------------------------------------------------------

    /**
     * Step 1 of the allocation pipeline: resolve each requested line to its
     * remaining refundable balance and its own tax ratio.
     *
     * Paid money comes from Order's versioned port. Null/1 preserves the
     * legacy human-approved tax-inclusive line_total contract. Version 2
     * reconstructs the frozen Checkout price/discount/tax fields, allocating
     * coupon and loyalty without deducting paid wallet/gift-card tenders.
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
            $monetaryOnly = array_key_exists('quantity', $line) && (int) $line['quantity'] === 0;
            $balance = bcsub($paidGross, (string) $orderItem->refunded_amount, 2);

            if (bccomp($balance, '0', 2) <= 0) {
                continue;
            }

            $lineQuantity = (int) $orderItem->quantity;
            $remainingQty = $lineQuantity - (int) $orderItem->refunded_qty;

            // The line still owes money but every unit is already accounted
            // for — nothing further can be released against it.
            if ($lineQuantity <= 0 || (! $monetaryOnly && $remainingQty <= 0)) {
                continue;
            }

            $unitGross = bcdiv($paidGross, (string) $lineQuantity, 4);

            $requestedQty = isset($line['quantity']) ? (int) $line['quantity'] : $remainingQty;
            $requestedQty = $monetaryOnly ? 0 : max(1, min($requestedQty, $remainingQty));

            // Cap the released value at the requested units' worth. Asking for
            // 1 of 5 units must not unlock the whole line.
            $quantityCap = $monetaryOnly || ($paidBasis->schemaVersion === 2 && $requestedQty === $remainingQty)
                ? $balance : bcmul($unitGross, (string) $requestedQty, 2);

            if (bccomp($quantityCap, $balance, 2) < 0) {
                $balance = $quantityCap;
            }

            if (bccomp($balance, '0', 2) <= 0) {
                continue;
            }

            $lineTax = bcmul((string) $orderItem->tax_amount, (string) $lineQuantity, 4);
            $taxRatio = bccomp($paidGross, '0', 2) === 0
                ? '0'
                : bcdiv($lineTax, $paidGross, 4);
            if ($paidBasis->schemaVersion === 2 && bccomp($taxRatio, '1', 4) > 0) {
                $taxRatio = '1.0000';
            }

            $result[] = [
                'order_item' => $orderItem,
                'balance' => $balance,
                'quantity' => $requestedQty,
                'unit_gross' => $unitGross,
                'tax_ratio' => $taxRatio,
                'monetary_only' => $monetaryOnly,
                'paid_tax_numerator' => $paidBasis->schemaVersion === 2 ? $lineTax : null,
                'paid_tax_denominator' => $paidBasis->schemaVersion === 2 ? $paidGross : null,
            ];

            $totalBalance = bcadd($totalBalance, $balance, 2);
        }

        return ['lines' => $result, 'total_balance' => $totalBalance];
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
            $tax = isset($line['paid_tax_numerator'], $line['paid_tax_denominator'])
                ? bcdiv(bcmul($share, $line['paid_tax_numerator'], 4), $line['paid_tax_denominator'], 2)
                : bcmul($share, $line['tax_ratio'], 2);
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
    public function allocate(Order $order, array $balancedLines, string $amount, ?object $actor = null, ?string $reason = null, bool $isWalletDestination = false, ?RefundCommand $command = null): array
    {
        return DB::transaction(function () use ($order, $balancedLines, $amount, $actor, $reason, $isWalletDestination, $command): array {
            $plan = $this->planAllocation($order, [
                'lines' => $balancedLines,
                'total_balance' => $this->sumLineBalances($balancedLines),
            ], $amount, lock: true);

            $refunds = [];

            foreach ($plan['legs'] as $leg) {
                $payment = $leg['payment'];

                // A manual leg is COMMITTED manual_pending (REQ-052-002), not
                // written pending and transitioned afterwards: process() runs
                // outside this transaction, so a failure there would strand the
                // row in `pending` — unreachable by settle() (needs
                // manual_pending) and by any webhook (manual gateways have
                // none). An unresolvable driver falls back to `pending`, the
                // conservative side: never record money as owed out-of-band
                // unless the driver actually said so.
                $initialStatus = $leg['kind'] === GatewayKind::MANUAL
                    ? RefundStatus::MANUAL_PENDING
                    : RefundStatus::PENDING;

                // A Wallet-destination refund is immediately successful via the
                // internal path (no external gateway); stamp the destination.
                if ($isWalletDestination) {
                    $initialStatus = RefundStatus::MANUAL_PENDING;
                }

                $refund = $this->refundRepository->create([
                    'tenant_id' => (int) $order->tenant_id,
                    'payment_id' => $payment->id,
                    'order_id' => $order->id,
                    'refund_command_id' => $command?->id,
                    'amount' => $leg['amount'],
                    'currency_id' => $payment->currency_id ?? $order->currency_id,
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
            ->whereIn('status', [PaymentStatusCode::PAID->value, PaymentStatusCode::PARTIAL_REFUND->value])
            ->orderBy('id');

        if ($lock) {
            $paymentsQuery->lockForUpdate();
        }

        $payments = $paymentsQuery->get();

        $remainingLines = $balances['lines'];
        $remainingAmount = $amount;
        $legs = [];

        foreach ($payments as $payment) {
            if (bccomp($remainingAmount, '0', 2) <= 0) {
                break;
            }

            $headroom = $this->availableHeadroom($payment);

            if (bccomp($headroom, '0', 2) <= 0) {
                continue;
            }

            $legAmount = bccomp($headroom, $remainingAmount, 2) < 0 ? $headroom : $remainingAmount;

            if (bccomp($legAmount, '0', 2) <= 0) {
                continue;
            }

            $items = $this->splitAllocationAcrossLines($remainingLines, $legAmount);

            $legs[] = [
                'payment' => $payment,
                'amount' => $legAmount,
                'kind' => $this->gatewayKindFor($payment),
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

        foreach ($allocatedItems as $item) {
            $share = bcadd($item['amount'], $item['tax_amount'], 2);
            $id = $item['order_item_id'];
            $consumedByOrderItem[$id] = bcadd($consumedByOrderItem[$id] ?? '0.00', $share, 2);
            $consumedQtyByOrderItem[$id] = ($consumedQtyByOrderItem[$id] ?? 0) + $item['quantity'];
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
                'payment_id' => $payment->id,
                'provider' => $payment->provider->value,
                'error' => $e->getMessage(),
            ]);

            return null;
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

    public function preview(Order $order, array $lines, string $amount): array
    {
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
        $legs = array_map(static function (array $leg): array {
            $payment = $leg['payment'];

            return [
                'payment_id' => $payment->id,
                'amount' => $leg['amount'],
                'kind' => $leg['kind']?->value,
                'settles_manually' => $leg['kind'] === GatewayKind::MANUAL,
                'provider' => $payment->provider->value,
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
            $existing = $this->findByIdempotencyKey((int) $order->tenant_id, $idempotencyKey);

            if ($existing !== []) {
                return $this->dispatchAllocatedRefunds($existing, $isWalletDestination);
            }
        }

        $this->validateAmount($order, $amount);

        // Allocation + persistence happen inside one transaction, which
        // closes before any external gateway call (REQ-052-009).
        try {
            $refunds = DB::transaction(function () use ($order, $lines, $amount, $actor, $reason, $isWalletDestination, $idempotencyKey, $sourceType, $sourceId): array {
                $command = RefundCommand::create([
                    'tenant_id' => (int) $order->tenant_id,
                    'order_id' => $order->id,
                    'idempotency_key' => $idempotencyKey,
                    'source_type' => $sourceType,
                    'source_id' => $sourceId,
                    'initiated_by_type' => $actor?->getMorphClass(),
                    'initiated_by_id' => $actor?->getKey(),
                ]);

                $balances = $this->refundableBalanceForLines($order, $lines, lockForUpdate: true);

                if (bccomp($amount, $balances['total_balance'], 2) > 0) {
                    throw new RefundAmountExceededException(
                        requested: $amount,
                        available: $balances['total_balance'],
                    );
                }

                $refunds = $this->allocate($order, $balances['lines'], $amount, $actor, $reason, isWalletDestination: $isWalletDestination, command: $command);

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
                $existing = $this->findByIdempotencyKey((int) $order->tenant_id, $idempotencyKey);

                if ($existing !== []) {
                    $refunds = $existing;
                } else {
                    throw $e;
                }
            } else {
                throw $e;
            }
        }

        return $this->dispatchAllocatedRefunds($refunds, $isWalletDestination);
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
    private function dispatchAllocatedRefunds(array $refunds, bool $isWalletDestination): array
    {
        foreach ($refunds as $index => $refund) {
            try {
                $refunds[$index] = $isWalletDestination
                    ? $this->settleWalletDestination($refund)
                    : $this->process($refund);
            } catch (Throwable $e) {
                Log::critical('Refund processing failed after allocation was committed.', [
                    'refund_id' => $refund->id,
                    'payment_id' => $refund->payment_id,
                    'gateway_reference' => $refund->provider_refund_id,
                    'error' => $e->getMessage(),
                ]);
            }
        }

        return $refunds;
    }

    /**
     * @return list<Refund>
     */
    protected function findByIdempotencyKey(int $tenantId, string $idempotencyKey): array
    {
        $command = RefundCommand::where('tenant_id', $tenantId)
            ->where('idempotency_key', $idempotencyKey)
            ->first();

        return $command === null ? [] : $command->refunds()->get()->all();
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

        $payment = $refund->payment;

        if (! $payment) {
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

        $idempotencyKey = "refund-{$refund->id}";

        try {
            $result = $driver->refund(
                $gateway,
                (string) $payment->provider_transaction_id,
                $this->toCents((string) $refund->amount),
                $idempotencyKey,
            );

            if ($result->providerRefundReference !== null) {
                $this->refundRepository->update([
                    'provider_refund_id' => $result->providerRefundReference,
                ], $refund->id);
            }

            $this->writeEvent($refund, 'refund.dispatched', [
                'successful' => $result->successful,
                'provider_refund_reference' => $result->providerRefundReference,
                'driver_status' => $result->status,
            ]);
        } catch (Throwable $e) {
            // The gateway call may have already moved money before this
            // exception surfaced (timeout, dropped ack, …) — REQ-052-009's
            // non-atomic dispatch risk. The refund row is never deleted or
            // reversed; a human reconciles against the gateway dashboard
            // starting from this log line.
            Log::critical('Refund gateway dispatch failed — manual reconciliation required.', [
                'refund_id' => $refund->id,
                'payment_id' => $payment->id,
                'gateway_reference' => $refund->provider_refund_id,
                'error' => $e->getMessage(),
            ]);

            $this->writeEvent($refund, 'refund.dispatch_failed', ['error' => $e->getMessage()]);
        }

        // Status intentionally stays PENDING regardless of dispatch outcome
        // — only a signature-verified webhook (markSucceeded/markFailed)
        // may move it (Payment contract, payment.md § Resolved decisions).
        return $refund->fresh();
    }

    public function settle(Refund $refund, object $actor, ?string $comment = null): Refund
    {
        return DB::transaction(function () use ($refund, $actor, $comment): Refund {
            /** @var Refund|null $locked */
            $locked = Refund::where('id', $refund->id)->lockForUpdate()->first();

            // Re-checked inside the row lock: a second concurrent settle()
            // blocks on lockForUpdate() until the first commits, then sees
            // status already SUCCEEDED and is rejected here — only one wins.
            if (! $locked || $locked->status !== RefundStatus::MANUAL_PENDING) {
                throw new InvalidRefundTransitionException('Only a manual_pending refund can be settled.');
            }

            $this->writeHistory($locked, RefundStatus::MANUAL_PENDING, RefundStatus::SUCCEEDED, $actor, $comment ?? 'Manually settled.');

            $this->refundRepository->update([
                'status' => RefundStatus::SUCCEEDED,
                'settled_at' => now(),
                'settled_by_type' => $actor->getMorphClass(),
                'settled_by_id' => $actor->getKey(),
            ], $locked->id);

            $settled = $locked->fresh();

            $this->writeEvent($settled, 'refund.settled', [
                'settled_by_type' => $actor->getMorphClass(),
                'settled_by_id' => $actor->getKey(),
                'comment' => $comment,
            ]);

            $this->syncCaches($settled->order);
            $this->attemptCommissionClawback($settled);
            RefundSucceeded::dispatch($settled);

            return $settled;
        });
    }

    /**
     * Withdraw an erroneous or no-longer-payable manual refund (BUG-007).
     * Row-locked, so a settle()/withdraw() race has exactly one winner —
     * the loser sees a status that is no longer manual_pending and is
     * rejected here.
     */
    public function withdraw(Refund $refund, object $actor, ?string $reason = null): Refund
    {
        return DB::transaction(function () use ($refund, $actor, $reason): Refund {
            /** @var Refund|null $locked */
            $locked = Refund::where('id', $refund->id)->lockForUpdate()->first();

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
            ], $locked->id);

            $withdrawn = $locked->fresh();

            $this->writeEvent($withdrawn, 'refund.withdrawn', [
                'withdrawn_by_type' => $actor->getMorphClass(),
                'withdrawn_by_id' => $actor->getKey(),
                'reason' => $reason,
            ]);

            // FAILED is not in RefundStatus::headroomReservingValues(), so
            // this recomputation is what actually releases the headroom the
            // manual_pending row was reserving.
            $this->syncCaches($withdrawn->order);

            return $withdrawn;
        });
    }

    public function markSucceeded(Refund $refund, ?string $providerRefundId = null, ?object $actor = null): Refund
    {
        return DB::transaction(function () use ($refund, $providerRefundId, $actor): Refund {
            /** @var Refund|null $locked */
            $locked = Refund::where('id', $refund->id)->lockForUpdate()->first();

            if (! $locked || $locked->status !== RefundStatus::PENDING) {
                throw new InvalidRefundTransitionException('Only a pending refund can be marked succeeded.');
            }

            $this->writeHistory($locked, RefundStatus::PENDING, RefundStatus::SUCCEEDED, $actor, 'Confirmed by payment webhook.');

            $update = ['status' => RefundStatus::SUCCEEDED, 'settled_at' => now()];

            if ($providerRefundId !== null) {
                $update['provider_refund_id'] = $providerRefundId;
            }

            $this->refundRepository->update($update, $locked->id);

            $succeeded = $locked->fresh();

            $this->writeEvent($succeeded, 'refund.succeeded', [
                'provider_refund_id' => $providerRefundId,
            ]);

            $this->syncCaches($succeeded->order);
            $this->attemptCommissionClawback($succeeded);
            app(GiftCardServiceInterface::class)->restoreRefund((int) $succeeded->tenant_id, (int) $succeeded->order_id, (int) $succeeded->id, (string) $succeeded->amount);

            // Publish a producer-owned integration event after this financial
            // commit. Loyalty (and future modules) consume it via queued
            // listeners to restore redemption value + reverse earned points.
            // dispatch() defers queued listeners until the surrounding commit.
            RefundSucceeded::dispatch($succeeded);

            return $succeeded;
        });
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
        return DB::transaction(function () use ($refund): Refund {
            /** @var Refund|null $locked */
            $locked = Refund::where('id', $refund->id)->lockForUpdate()->first();

            if (! $locked || $locked->status === RefundStatus::SUCCEEDED) {
                return $locked ?? $refund; // idempotent
            }

            if (! in_array($locked->status, [RefundStatus::MANUAL_PENDING, RefundStatus::PENDING], true)) {
                throw new InvalidRefundTransitionException('Only a pending/manual-pending Wallet refund can be settled.');
            }

            $this->writeHistory($locked, $locked->status, RefundStatus::SUCCEEDED, null, 'Wallet store-credit destination settled internally.');

            $this->refundRepository->update([
                'status' => RefundStatus::SUCCEEDED,
                'settled_at' => now(),
            ], $locked->id);

            $succeeded = $locked->fresh();

            $this->writeEvent($succeeded, 'refund.succeeded', ['destination' => 'wallet']);
            $this->syncCaches($succeeded->order);

            // dispatch() defers queued listeners until the surrounding commit.
            RefundSucceeded::dispatch($succeeded);

            return $succeeded;
        });
    }

    public function markFailed(Refund $refund, ?string $failureReason = null, ?object $actor = null): Refund
    {
        return DB::transaction(function () use ($refund, $failureReason, $actor): Refund {
            /** @var Refund|null $locked */
            $locked = Refund::where('id', $refund->id)->lockForUpdate()->first();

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

            return $failed;
        });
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
            ->whereIn('status', [PaymentStatusCode::PAID->value, PaymentStatusCode::PARTIAL_REFUND->value])
            ->get();

        $total = '0.00';

        foreach ($payments as $payment) {
            $total = bcadd($total, $this->availableHeadroom($payment), 2);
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

    public function findPendingByPayment(int $paymentId, ?string $providerRefundId = null): ?Refund
    {
        return $this->refundRepository->findPendingByPayment($paymentId, $providerRefundId);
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
