<?php

declare(strict_types=1);

namespace Modules\Refund\App\Services;

use Illuminate\Contracts\Container\BindingResolutionException;
use Illuminate\Contracts\Container\Container;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Modules\Cart\App\Exceptions\FeatureUnavailableException;
use Modules\Order\App\Enums\PaymentStatus as OrderPaymentStatus;
use Modules\Order\App\Models\Order;
use Modules\Order\App\Models\OrderItem;
use Modules\Payment\App\Enums\GatewayKind;
use Modules\Payment\App\Enums\PaymentStatus;
use Modules\Payment\App\Models\Payment;
use Modules\Payment\App\Models\PaymentGateway;
use Modules\Refund\App\Contracts\RefundServiceInterface;
use Modules\Refund\App\Enums\RefundStatus;
use Modules\Refund\App\Exceptions\InvalidRefundTransitionException;
use Modules\Refund\App\Exceptions\RefundAmountExceededException;
use Modules\Refund\App\Models\Refund;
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
     * Tax formula (human-approved hard override — supersedes spec.md):
     *   - order_items.line_total is the customer-paid, tax-inclusive,
     *     post-discount amount Cart wrote from PriceQuote.subtotal.
     *   - refundable balance = line_total − refunded_amount.
     *   - order_items.tax_amount is PER-UNIT, so the line's total tax is
     *     tax_amount × quantity, and tax_ratio = line_tax / line_total
     *     (0 when line_total is 0 — never divide by zero).
     *
     * @param  list<array{order_item_id:int, quantity?:int}>  $lines
     * @return array{lines: list<array{order_item: OrderItem, balance: string, quantity: int, tax_ratio: string}>, total_balance: string}
     */
    public function refundableBalanceForLines(Order $order, array $lines, bool $lockForUpdate = false): array
    {
        $orderItemIds = array_map(static fn (array $line): int => (int) $line['order_item_id'], $lines);

        $query = OrderItem::where('order_id', $order->id)
            ->where('tenant_id', $order->tenant_id)
            ->whereIn('id', $orderItemIds);

        if ($lockForUpdate) {
            $query->lockForUpdate();
        }

        $orderItems = $query->get()->keyBy('id');

        $result = [];
        $totalBalance = '0.00';

        foreach ($lines as $line) {
            $orderItem = $orderItems->get((int) $line['order_item_id']);

            if (! $orderItem) {
                continue;
            }

            $balance = bcsub((string) $orderItem->line_total, (string) $orderItem->refunded_amount, 2);

            if (bccomp($balance, '0', 2) <= 0) {
                continue;
            }

            $lineTax = bcmul((string) $orderItem->tax_amount, (string) $orderItem->quantity, 4);
            $taxRatio = bccomp((string) $orderItem->line_total, '0', 2) === 0
                ? '0'
                : bcdiv($lineTax, (string) $orderItem->line_total, 4);

            $result[] = [
                'order_item' => $orderItem,
                'balance' => $balance,
                'quantity' => isset($line['quantity']) ? (int) $line['quantity'] : (int) $orderItem->quantity,
                'tax_ratio' => $taxRatio,
            ];

            $totalBalance = bcadd($totalBalance, $balance, 2);
        }

        return ['lines' => $result, 'total_balance' => $totalBalance];
    }

    /**
     * amount − SUM(refunds.amount WHERE status IN pending, manual_pending,
     * succeeded) for this payment, clamped at zero.
     */
    public function availableHeadroom(Payment $payment): string
    {
        $reserved = $this->refundRepository->reservedHeadroom((int) $payment->id);
        $available = bcsub((string) $payment->amount, $reserved, 2);

        return bccomp($available, '0', 2) < 0 ? '0.00' : $available;
    }

    /**
     * Pro-rata split of one payment leg's amount across the still-open
     * lines, by remaining balance. The last line absorbs whatever remains
     * of legAmount instead of its own independently-rounded share, so
     * SUM(amount + tax_amount) across the returned rows equals legAmount
     * exactly regardless of how the division rounds.
     *
     * @param  list<array{order_item: OrderItem, balance: string, quantity: int, tax_ratio: string}>  $balancedLines
     * @return list<array{order_item_id: int, quantity: int, amount: string, tax_amount: string}>
     */
    public function splitAllocationAcrossLines(array $balancedLines, string $legAmount): array
    {
        $totalBalance = $this->sumLineBalances($balancedLines);

        if (bccomp($totalBalance, '0', 2) <= 0 || bccomp($legAmount, '0', 2) <= 0) {
            return [];
        }

        $result = [];
        $allocated = '0.00';
        $lastIndex = count($balancedLines) - 1;

        foreach (array_values($balancedLines) as $index => $line) {
            $remainingLeg = bcsub($legAmount, $allocated, 2);

            if ($index === $lastIndex) {
                $share = $remainingLeg;
            } else {
                $proportion = bcdiv($line['balance'], $totalBalance, 6);
                $share = bcmul($legAmount, $proportion, 2);

                // Guard against cumulative 2-decimal rounding pushing the
                // non-last shares past legAmount, which would leave the
                // last line a negative remainder.
                if (bccomp($share, $remainingLeg, 2) > 0) {
                    $share = $remainingLeg;
                }
            }

            if (bccomp($share, '0', 2) <= 0) {
                continue;
            }

            $tax = bcmul($share, $line['tax_ratio'], 2);
            $net = bcsub($share, $tax, 2);

            $result[] = [
                'order_item_id' => $line['order_item']->id,
                'quantity' => $line['quantity'],
                'amount' => $net,
                'tax_amount' => $tax,
            ];

            $allocated = bcadd($allocated, $share, 2);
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
    public function allocate(Order $order, array $balancedLines, string $amount, ?object $actor = null, ?string $reason = null): array
    {
        return DB::transaction(function () use ($order, $balancedLines, $amount, $actor, $reason): array {
            $plan = $this->planAllocation($order, [
                'lines' => $balancedLines,
                'total_balance' => $this->sumLineBalances($balancedLines),
            ], $amount, lock: true);

            $refunds = [];

            foreach ($plan['legs'] as $leg) {
                $payment = $leg['payment'];

                $refund = $this->refundRepository->create([
                    'tenant_id' => (int) $order->tenant_id,
                    'payment_id' => $payment->id,
                    'order_id' => $order->id,
                    'amount' => $leg['amount'],
                    'currency_id' => $payment->currency_id ?? $order->currency_id,
                    'reason' => $reason,
                    'status' => RefundStatus::PENDING,
                    'initiated_by_type' => $actor?->getMorphClass(),
                    'initiated_by_id' => $actor?->getKey(),
                ]);

                $this->writeHistory($refund, null, RefundStatus::PENDING, $actor, 'Refund allocated.');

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
     * @param  array{lines: list<array{order_item: OrderItem, balance: string, quantity: int, tax_ratio: string}>, total_balance: string}  $balances
     * @return array{lines: list<array{order_item: OrderItem, balance: string, quantity: int, tax_ratio: string}>, legs: list<array{payment: Payment, amount: string, items: list<array{order_item_id: int, quantity: int, amount: string, tax_amount: string}>}>}
     */
    private function planAllocation(Order $order, array $balances, string $amount, bool $lock): array
    {
        if (bccomp($amount, $balances['total_balance'], 2) > 0) {
            throw new RefundAmountExceededException(
                requested: $amount,
                available: $balances['total_balance'],
            );
        }

        $paymentsQuery = Payment::where('order_id', $order->id)
            ->whereIn('status', [PaymentStatus::PAID, PaymentStatus::PARTIAL_REFUND])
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
     * @param  list<array{order_item: OrderItem, balance: string, quantity: int, tax_ratio: string}>  $balancedLines
     * @param  list<array{order_item_id: int, quantity: int, amount: string, tax_amount: string}>  $allocatedItems
     * @return list<array{order_item: OrderItem, balance: string, quantity: int, tax_ratio: string}>
     */
    private function reduceLineBalances(array $balancedLines, array $allocatedItems): array
    {
        $consumedByOrderItem = [];

        foreach ($allocatedItems as $item) {
            $share = bcadd($item['amount'], $item['tax_amount'], 2);
            $id = $item['order_item_id'];
            $consumedByOrderItem[$id] = bcadd($consumedByOrderItem[$id] ?? '0.00', $share, 2);
        }

        $result = [];

        foreach ($balancedLines as $line) {
            $consumed = $consumedByOrderItem[$line['order_item']->id] ?? '0.00';
            $newBalance = bcsub($line['balance'], $consumed, 2);

            if (bccomp($newBalance, '0', 2) > 0) {
                $line['balance'] = $newBalance;
                $result[] = $line;
            }
        }

        return $result;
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
            'tax_ratio' => $line['tax_ratio'],
        ], $balances['lines']);

        $legs = array_map(function (array $leg): array {
            $payment = $leg['payment'];
            $driver = $this->container->make("payment-gateway.{$payment->provider->value}");

            return [
                'payment_id' => $payment->id,
                'amount' => $leg['amount'],
                'kind' => $driver->capabilities()->kind->value,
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
    ): array {
        if ($method === 'wallet') {
            throw new FeatureUnavailableException('wallet');
        }

        $this->validateAmount($order, $amount);

        // Allocation + persistence happen inside one transaction, which
        // closes before any external gateway call (REQ-052-009).
        $refunds = DB::transaction(function () use ($order, $lines, $amount, $actor, $reason): array {
            $balances = $this->refundableBalanceForLines($order, $lines, lockForUpdate: true);

            if (bccomp($amount, $balances['total_balance'], 2) > 0) {
                throw new RefundAmountExceededException(
                    requested: $amount,
                    available: $balances['total_balance'],
                );
            }

            return $this->allocate($order, $balances['lines'], $amount, $actor, $reason);
        });

        foreach ($refunds as $refund) {
            try {
                $this->process($refund);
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

    public function process(Refund $refund): Refund
    {
        $payment = $refund->payment;

        if (! $payment) {
            Log::critical('Refund has no associated payment to process.', ['refund_id' => $refund->id]);

            return $refund;
        }

        $driver = $this->container->make("payment-gateway.{$payment->provider->value}");
        $capabilities = $driver->capabilities();

        if ($capabilities->kind === GatewayKind::MANUAL) {
            $this->transitionStatus($refund, RefundStatus::MANUAL_PENDING, null, 'Manual gateway — awaiting settlement.');
            $this->syncCaches($refund->order);

            return $refund->fresh();
        }

        $gateway = PaymentGateway::where('tenant_id', $payment->tenant_id)
            ->where('provider', $payment->provider)
            ->where('is_active', true)
            ->first();

        if (! $gateway) {
            Log::critical('Refund dispatch skipped: no active payment gateway configured for this provider.', [
                'refund_id' => $refund->id,
                'payment_id' => $payment->id,
                'tenant_id' => $payment->tenant_id,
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

            $this->syncCaches($settled->order);
            $this->attemptCommissionClawback($settled);

            return $settled;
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

            $update = ['status' => RefundStatus::SUCCEEDED];

            if ($providerRefundId !== null) {
                $update['provider_refund_id'] = $providerRefundId;
            }

            $this->refundRepository->update($update, $locked->id);

            $succeeded = $locked->fresh();

            $this->syncCaches($succeeded->order);
            $this->attemptCommissionClawback($succeeded);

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
        $headroom = $this->totalHeadroom($order);

        // The true ceiling is whichever is tighter: what the ledger still
        // owes back, or what the payments can still absorb.
        $available = bccomp($balances['total_balance'], $headroom, 2) <= 0
            ? $balances['total_balance']
            : $headroom;

        if (bccomp($amount, $available, 2) > 0) {
            throw new RefundAmountExceededException(
                requested: $amount,
                available: $available,
            );
        }
    }

    private function totalHeadroom(Order $order): string
    {
        $payments = Payment::where('order_id', $order->id)
            ->whereIn('status', [PaymentStatus::PAID, PaymentStatus::PARTIAL_REFUND])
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

    private function syncPaymentCaches(Order $order): void
    {
        $payments = Payment::where('order_id', $order->id)->get();

        foreach ($payments as $payment) {
            $succeededAmounts = Refund::where('payment_id', $payment->id)
                ->where('status', RefundStatus::SUCCEEDED)
                ->pluck('amount');

            $succeeded = '0.00';

            foreach ($succeededAmounts as $amount) {
                $succeeded = bcadd($succeeded, (string) $amount, 2);
            }

            $update = ['refunded_amount' => $succeeded];

            if (bccomp($succeeded, '0', 2) > 0) {
                $update['refunded_at'] = $payment->refunded_at ?? now();
                $update['status'] = bccomp($succeeded, (string) $payment->amount, 2) >= 0
                    ? PaymentStatus::REFUNDED
                    : PaymentStatus::PARTIAL_REFUND;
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

            // Query-builder update — order_items.refunded_amount/refunded_qty
            // are Refund-owned cache columns (T034); OrderItem's own
            // $fillable in Modules/Order is intentionally left untouched.
            OrderItem::where('id', $item->id)->update([
                'refunded_amount' => $entry['amount'],
                'refunded_qty' => $entry['qty'],
            ]);
        }
    }

    private function syncOrderCaches(Order $order): void
    {
        $succeededAmounts = Refund::where('order_id', $order->id)
            ->where('status', RefundStatus::SUCCEEDED)
            ->pluck('amount');

        $refundedTotal = '0.00';

        foreach ($succeededAmounts as $amount) {
            $refundedTotal = bcadd($refundedTotal, (string) $amount, 2);
        }

        $update = ['refunded_total' => $refundedTotal];

        if (bccomp($refundedTotal, '0', 2) > 0) {
            $update['payment_status'] = bccomp($refundedTotal, (string) $order->grand_total, 2) >= 0
                ? OrderPaymentStatus::REFUNDED
                : OrderPaymentStatus::PARTIAL_REFUND;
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
        return $this->refundRepository->findForVendor($vendorId, $tenantId, $refundId);
    }

    public function listForVendor(int $vendorId, int $tenantId, array $filters = [], int $perPage = 15): LengthAwarePaginator
    {
        return $this->refundRepository->listForVendor($vendorId, $tenantId, $filters, $perPage);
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
