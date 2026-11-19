<?php

declare(strict_types=1);

namespace Modules\Order\App\Services;

use Illuminate\Contracts\Container\BindingResolutionException;
use Illuminate\Contracts\Container\Container;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Modules\Admin\App\Models\Admin;
use Modules\BaseModule\App\Repositories\CustomBaseRepository;
use Modules\BaseModule\App\Services\BaseService;
use Modules\Coupon\App\Contracts\CouponRedemptionServiceInterface;
use Modules\Coupon\App\Enums\CouponRedemptionStatus;
use Modules\Coupon\App\Models\CouponRedemption;
use Modules\FlashSale\App\Contracts\FlashSaleAllocationInterface;
use Modules\GiftCard\App\Contracts\GiftCardServiceInterface;
use Modules\Inventory\App\Contracts\InventoryServiceInterface;
use Modules\Inventory\App\Exceptions\InsufficientStockException;
use Modules\Inventory\App\Models\InventoryReservation;
use Modules\Loyalty\App\Contracts\LoyaltyCheckoutInterface;
use Modules\Order\App\Contracts\FulfillmentPaymentPolicyInterface;
use Modules\Order\App\Contracts\OrderServiceInterface;
use Modules\Order\App\Contracts\PhysicalHandoffReadInterface;
use Modules\Order\App\Enums\OrderStatus;
use Modules\Order\App\Enums\OrderStatusCode;
use Modules\Order\App\Enums\PaymentStatus;
use Modules\Order\App\Enums\ShippingStatus;
use Modules\Order\App\Events\OrderCancelled;
use Modules\Order\App\Events\OrderConfirmed;
use Modules\Order\App\Events\OrderDelivered;
use Modules\Order\App\Events\OrderStatusChanged;
use Modules\Order\App\Exceptions\InvalidOrderStatusTransitionException;
use Modules\Order\App\Jobs\NotifyOrderSettlementReview;
use Modules\Payment\App\Services\FlashSalePaymentState;
use Modules\Order\App\Models\Order;
use Modules\Order\App\Models\OrderNote;
use Modules\Order\App\Repositories\OrderItemRepository;
use Modules\Order\App\Repositories\OrderRepository;
use Modules\Refund\App\Contracts\RefundServiceInterface;
use Modules\TenantAdmin\App\Models\TenantAdmin;
use Modules\User\App\Models\User;
use Modules\VendorAdmin\App\Models\VendorAdmin;
use Modules\Wallet\App\Contracts\WalletCheckoutInterface;
use Modules\Wallet\App\DTOs\Checkout\WalletCaptureData;
use Modules\Wallet\App\DTOs\Checkout\WalletOrderReleaseData;

class OrderService extends BaseService implements OrderServiceInterface
{
    /**
     * Single declarative transition table.
     * Keys are the source status; values are the allowed target statuses.
     *
     * Graph per doc REQ-050-003:
     *   pending   → {confirmed, cancelled}
     *   confirmed → {processing, cancelled}
     *   processing → {shipped, cancelled}
     *   shipped  → {delivered}
     *   delivered → {refund_requested}
     *   refund_requested → {refunded, confirmed}
     */
    private const TRANSITION_MAP = [
        OrderStatus::PENDING->value => [OrderStatus::CONFIRMED, OrderStatus::CANCELLED],
        OrderStatus::CONFIRMED->value => [OrderStatus::PROCESSING, OrderStatus::CANCELLED],
        OrderStatus::PROCESSING->value => [OrderStatus::SHIPPED, OrderStatus::CANCELLED],
        OrderStatus::SHIPPED->value => [OrderStatus::DELIVERED],
        OrderStatus::DELIVERED->value => [OrderStatus::REFUND_REQUESTED],
        OrderStatus::REFUND_REQUESTED->value => [OrderStatus::REFUNDED, OrderStatus::CONFIRMED],
    ];

    /**
     * Statuses from which only Tenant Admin / Platform Admin may cancel.
     * Per Clarifications: cancellation past `processing` is Tenant-Admin-only.
     *
     * Vendor Admin may cancel at pending/confirmed but NOT at processing+.
     */
    private const CANCEL_REQUIRES_ADMIN_STATUSES = [
        OrderStatus::PROCESSING->value,
    ];

    public function __construct(
        protected readonly OrderRepository $orderRepository,
        protected readonly OrderItemRepository $orderItemRepository,
        protected readonly Container $container,
    ) {}

    protected function getRepository(): CustomBaseRepository
    {
        return $this->orderRepository;
    }

    // ---------------------------------------------------------------------
    // Status State Machine
    // ---------------------------------------------------------------------

    public function updateStatus(Order $order, OrderStatus $to, mixed $actor, ?string $comment = null): Order
    {
        return DB::transaction(function () use ($order, $to, $actor, $comment): Order {
            $order = $this->lockOrder($order);
            $from = $order->status;
            $this->guardTransition($from, $to);
            $this->guardCancellation($from, $to, $actor);
            if ($to === OrderStatus::CANCELLED && $this->hasPhysicalObligation($order)) {
                throw new InvalidOrderStatusTransitionException($from, $to, __('order::app.already-dispatched'));
            }
            if ($to === OrderStatus::CANCELLED && $this->hasUnresolvedFlashPayment($order)) {
                throw new InvalidOrderStatusTransitionException($from, $to, __('invoice::app.checkout.flash-payment-pending'));
            }

            if ($from === OrderStatus::REFUND_REQUESTED || ($to === OrderStatus::REFUND_REQUESTED && $actor instanceof VendorAdmin)) {
                if (! ($actor instanceof TenantAdmin || $actor instanceof Admin)) {
                    throw new InvalidOrderStatusTransitionException($from, $to, __('order::app.refund-authority'));
                }
            }
            if ($to === OrderStatus::REFUNDED && ($order->payment_status !== PaymentStatus::REFUNDED
                || bccomp((string) $order->refunded_total, '0', 2) <= 0
                || bccomp($this->container->make(RefundServiceInterface::class)->settledTotalForOrder($order), (string) $order->grand_total, 2) < 0)) {
                throw new InvalidOrderStatusTransitionException($from, $to, __('order::app.refund-incomplete'));
            }
            if ($order->settlement_review_at) {
                throw new InvalidOrderStatusTransitionException($from, $to, __('order::app.settlement-review'));
            }
            if (in_array($to, [OrderStatus::SHIPPED, OrderStatus::DELIVERED], true)) {
                // Physical stages belong to the receipt port. Editable statuses cannot
                // bypass sealed quantities, independent proof or test provenance.
                throw new InvalidOrderStatusTransitionException($from, $to, __('order::app.physical-proof-required'));
            }

            // Update the order status
            $order->forceFill(['status' => $to])->save();

            // Write status history row
            $historyProducer = fn () => $order->statusHistory()->create([
                'tenant_id' => $order->tenant_id,
                'from_status' => $from->value,
                'to_status' => $to->value,
                'comment' => $comment,
                'changed_by_id' => $actor->id ?? $actor->getKey() ?? null,
                'changed_by_type' => $actor->getMorphClass() ?? get_class($actor),
                'created_at' => now(),
            ]);
            if ($to === OrderStatus::CANCELLED) {
                app(OrderOperationsProducerContext::class)->noHandoff($historyProducer);
            } else {
                $historyProducer();
            }

            // Dispatch domain events
            OrderStatusChanged::dispatch($order, $from, $to, $actor, $comment);

            match ($to) {
                OrderStatus::CONFIRMED => OrderConfirmed::dispatch($order),
                OrderStatus::CANCELLED => $this->handleCancellation($order, $comment ?? '', $actor),
                OrderStatus::DELIVERED => OrderDelivered::dispatch($order),
                default => null,
            };

            return $order->fresh(['items', 'addresses', 'statusHistory']);
        });
    }

    /**
     * Guard that the transition is in the allowed map.
     */
    protected function guardTransition(OrderStatus $from, OrderStatus $to): void
    {
        $allowed = self::TRANSITION_MAP[$from->value] ?? [];

        if (! in_array($to, $allowed, true)) {
            throw new InvalidOrderStatusTransitionException($from, $to);
        }
    }

    /**
     * Guard the actor restriction on cancellation.
     * Vendor Admin cannot cancel once order has reached `processing`.
     */
    protected function guardCancellation(OrderStatus $from, OrderStatus $to, mixed $actor): void
    {
        if ($to !== OrderStatus::CANCELLED) {
            return;
        }

        // If the source status requires admin-only cancellation
        if (in_array($from->value, self::CANCEL_REQUIRES_ADMIN_STATUSES, true)) {
            $actorClass = $actor->getMorphClass() ?? get_class($actor);

            // Only TenantAdmin and Admin are allowed
            $isAdmin = in_array($actorClass, [
                TenantAdmin::class,
                Admin::class,
            ], true);

            if (! $isAdmin) {
                throw new InvalidOrderStatusTransitionException(
                    $from,
                    $to,
                    'Only a Tenant Admin may cancel an order in this status.',
                );
            }
        }
    }

    /**
     * Handle cancellation side effects: release inventory reservations,
     * release the coupon redemption, release Loyalty/Wallet tenders, and —
     * for an order the customer already paid for — initiate the automatic
     * refund of the unrefunded remainder (business-rules: cancellation of a
     * paid order triggers an automatic refund).
     *
     * @param  mixed  $actor  Who triggered the cancellation (morphable), or
     *                        null for system/webhook-driven paths.
     */
    protected function handleCancellation(Order $order, string $reason = '', mixed $actor = null): void
    {
        // The caller's instance may predate a payment webhook that landed
        // after it was loaded — re-read payment_status/refunded_total so
        // the auto-refund decision below is made on current data.
        $order->refresh();
        $flashInvoice = $this->hasFlashInvoiceAllocations($order);

        if ($this->container->bound(FlashSaleAllocationInterface::class)) {
            $allocations = $this->container->make(FlashSaleAllocationInterface::class);
            if (in_array($order->payment_status, [PaymentStatus::PAID, PaymentStatus::PARTIAL_REFUND, PaymentStatus::REFUNDED], true)) {
                $allocations->captureForOrder((int) $order->tenant_id, (int) $order->id);
            } else {
                $allocations->releaseForOrder((int) $order->tenant_id, (int) $order->id);
            }
        }

        $inventory = $this->resolveInventoryService();
        $reservations = InventoryReservation::query()->where('tenant_id', $order->tenant_id)
            ->where('referenceable_type', $order->getMorphClass())
            ->where('referenceable_id', $order->id)->orderBy('id')->lockForUpdate()->get();

        foreach ($reservations as $reservation) {
            if ($reservation->status->isActive()) {
                $inventory->releaseReservation($reservation);
            }
        }

        // Give the coupon's usage slot back (idempotent — already-released
        // rows are skipped).
        if (bccomp((string) ($order->gift_card_total ?? '0'), '0', 2) > 0) {
            $this->container->make(GiftCardServiceInterface::class)->releaseOrder((int) $order->tenant_id, (int) $order->id, 'order-cancelled:'.$order->id);
        }
        $this->releaseCouponRedemptions($order);

        // Loyalty reservation release: idempotent, so safe even when failOrder
        // already released. Covers explicit status-driven cancellations.
        $this->releaseLoyaltyReservation($order, 'order-cancelled:'.$order->id);
        $this->releaseWalletTender($order, 'order-cancelled');
        if ($flashInvoice) {
            $this->container->make(FlashSalePaymentState::class)->reconcileUncollectedCod($order);
        }

        // Paid order → automatic refund of whatever has not been refunded
        // yet. Runs after commit (gateway call) and never breaks cancellation.
        $this->initiateCancellationRefund($order, $actor);

        OrderCancelled::dispatch($order, $reason);
    }

    /**
     * Automatic refund on cancellation of a paid order. The refund is
     * dispatched via DB::afterCommit because RefundService::initiate()
     * performs the gateway call — it must never run while the cancellation
     * transaction still holds its locks, and a gateway failure must never
     * roll the cancellation back. Idempotent through Refund's own
     * tenant-scoped idempotency key (`order-cancel:{id}`).
     */
    protected function initiateCancellationRefund(Order $order, mixed $actor): void
    {
        if (! in_array($order->payment_status, [PaymentStatus::PAID, PaymentStatus::PARTIAL_REFUND], true)) {
            return;
        }

        $remaining = bcsub(
            (string) ($order->grand_total ?? '0.00'),
            (string) ($order->refunded_total ?? '0.00'),
            2,
        );
        if (bccomp($remaining, '0.00', 2) <= 0) {
            return;
        }

        if (! interface_exists(RefundServiceInterface::class)) {
            return;
        }

        try {
            $refundService = $this->container->make(RefundServiceInterface::class);
        } catch (BindingResolutionException) {
            // Refund module disabled — cancellation proceeds without auto-refund.
            return;
        }

        $lines = $order->items()
            ->pluck('id')
            ->map(fn ($id): array => ['order_item_id' => (int) $id])
            ->values()
            ->all();

        if ($lines === []) {
            return;
        }

        $refundActor = is_object($actor) ? $actor : null;

        DB::afterCommit(function () use ($refundService, $order, $lines, $remaining, $refundActor): void {
            try {
                // Refund's ceiling is the unrefunded line balance (line_total
                // is tax-inclusive but excludes shipping/coupon/loyalty), so
                // an order with shipping has grand_total > SUM(line_total).
                // Ask Refund for the real ceiling and never request more.
                $balance = (string) ($refundService->refundableBalanceForLines($order, $lines)['total_balance'] ?? '0.00');
                $amount = bccomp($remaining, $balance, 2) < 0 ? $remaining : $balance;

                if (bccomp($amount, '0.00', 2) <= 0) {
                    return;
                }

                $refundService->initiate(
                    $order,
                    $lines,
                    $amount,
                    $refundActor,
                    'gateway',
                    'order-cancelled',
                    'order-cancel:'.$order->id,
                );
            } catch (\Throwable $e) {
                Log::error('Automatic refund on order cancellation failed.', [
                    'order_id' => $order->id,
                    'tenant_id' => $order->tenant_id,
                    'amount' => $remaining,
                    'exception' => $e->getMessage(),
                ]);
            }
        });
    }

    protected function confirmCouponRedemptions(Order $order): void
    {
        if (! interface_exists(CouponRedemptionServiceInterface::class)) {
            return;
        }

        try {
            $redemptions = $this->couponRedemptionsFor($order);
            if ($redemptions->isEmpty()) {
                return;
            }

            $service = $this->container->make(CouponRedemptionServiceInterface::class);

            foreach ($redemptions as $redemption) {
                if ($redemption->status === CouponRedemptionStatus::PENDING->value) {
                    $service->confirm($redemption);
                }
            }
        } catch (BindingResolutionException) {
            // Coupon module disabled — confirmation remains available.
        } catch (\Throwable $e) {
            Log::error('Coupon redemption confirmation failed.', [
                'order_id' => $order->id,
                'exception' => $e->getMessage(),
            ]);
        }
    }

    /**
     * Payment failed / order cancelled — give the coupon's usage slot back.
     * Idempotent: already-released rows are skipped.
     */
    protected function releaseCouponRedemptions(Order $order): void
    {
        if (! interface_exists(CouponRedemptionServiceInterface::class)) {
            return;
        }

        try {
            $redemptions = $this->couponRedemptionsFor($order);
            if ($redemptions->isEmpty()) {
                return;
            }

            // The cart-wide coupon is keyed to the first vendor order of the
            // checkout. Its usage slot is only given back once no sibling
            // order on the same invoice still benefits from the discount.
            if ($order->invoice_id !== null
                && Order::where('invoice_id', $order->invoice_id)
                    ->where('id', '!=', $order->id)
                    ->where('status', '!=', OrderStatusCode::CANCELLED->value)
                    ->exists()) {
                return;
            }

            $service = $this->container->make(CouponRedemptionServiceInterface::class);

            foreach ($redemptions as $redemption) {
                if ($redemption->status !== CouponRedemptionStatus::RELEASED->value) {
                    $service->release($redemption);
                }
            }
        } catch (BindingResolutionException) {
            // Coupon module disabled — cancellation remains available.
        } catch (\Throwable $e) {
            Log::error('Coupon redemption release failed.', [
                'order_id' => $order->id,
                'exception' => $e->getMessage(),
            ]);
        }
    }

    // ---------------------------------------------------------------------
    // Query Scopes
    // ---------------------------------------------------------------------

    public function listForTenant(int $tenantId, array $filters = [], int $perPage = 15): LengthAwarePaginator
    {
        $filters = array_merge($filters, ['tenantId' => $tenantId]);

        return $this->orderRepository
            ->getAll(filters: $filters, with: ['user', 'vendor', 'items', 'statusHistory'])
            ->paginate($perPage);
    }

    public function findOneForTenant(int $tenantId, int $id): Order
    {
        $order = Order::where('tenant_id', $tenantId)->find($id);
        if (! $order) {
            throw new ModelNotFoundException(__('order::app.errors.not-found'));
        }

        return $order->load(['user', 'vendor', 'items', 'addresses', 'statusHistory', 'notes']);
    }

    /**
     * Vendor-scoped list for the `vendor-api` surface.
     *
     * Same contract as `findOneForVendor()`: the `vendorId` filter scopes
     * visibility by `orders.vendor_id` (one order = one vendor), and `items`
     * is still eager-loaded constrained to `order_items.vendor_id = $vendorId`
     * as defence in depth (REQ-079-009) — a line whose snapshot disagrees
     * with the order's owner is never shown to the vendor.
     *
     * Scoping keys are merged last by the caller so a client-supplied query
     * string can never widen them.
     */
    public function listForVendor(int $tenantId, int $vendorId, array $filters = [], int $perPage = 15): LengthAwarePaginator
    {
        $filters = array_merge($filters, ['tenantId' => $tenantId, 'vendorId' => $vendorId]);

        return $this->orderRepository
            ->getAll(filters: $filters, with: [
                'user',
                // Resolves OrderResource's `currency` embed; a belongsTo, so
                // one extra query for the whole page, not one per row.
                'currency',
                'items' => fn ($query) => $query->where('vendor_id', $vendorId),
                'statusHistory',
            ])
            ->paginate($perPage);
    }

    /**
     * Vendor-scoped read for the `vendor-api` surface.
     *
     * Two things make this different from `findOneForTenant()`, and both are
     * security-relevant:
     *
     *  1. Ownership is decided by `orders.vendor_id` — the immutable
     *     per-order snapshot frozen at checkout (one order per vendor group),
     *     not by joining the live `products` table. A product that later
     *     changed vendor, or was deleted, must not silently re-authorize or
     *     404 an order that was genuinely sold by this vendor (AUTH-001).
     *  2. `items` is still eager-loaded **constrained to
     *     `order_items.vendor_id = $vendorId`** as defence in depth, so a
     *     vendor can never receive a sibling vendor's product names, SKUs,
     *     quantities or amounts (REQ-079-009). Redaction lives in the query,
     *     not in the resource — mirroring
     *     `InvoiceRepository::vendorScopedItemsRelation()`.
     *
     * A cross-tenant or non-owned order raises ModelNotFoundException → 404,
     * never 403, so vendors cannot enumerate other tenants' orders.
     */
    public function findOneForVendor(int $tenantId, int $vendorId, int $id): Order
    {
        $order = Order::where('tenant_id', $tenantId)
            ->where('id', $id)
            ->where('vendor_id', $vendorId)
            ->with([
                'user',
                // Resolves OrderResource's `currency` embed.
                'currency',
                'items' => fn ($query) => $query->where('vendor_id', $vendorId),
                'addresses',
                'statusHistory',
                // Money trail + umbrella invoice, mirroring the admin show
                // (`OrderController::show`) so the vendor resource can embed
                // `payments` / `invoice_id` — the order already belongs to
                // this vendor, so no extra scoping is required here.
                'payments',
                'invoice',
            ])
            ->first();

        if (! $order) {
            throw new ModelNotFoundException(__('order::app.errors.not-found'));
        }

        return $order;
    }

    public function listForUser(int $userId, int $tenantId, array $filters = [], int $perPage = 15): LengthAwarePaginator
    {
        $filters = array_merge($filters, ['tenantId' => $tenantId, 'userId' => $userId]);

        return $this->orderRepository
            ->getAll(filters: $filters, with: ['items', 'addresses', 'statusHistory'])
            ->paginate($perPage);
    }

    public function findOneForUser(int $userId, int $tenantId, int $id): Order
    {
        $order = Order::where('tenant_id', $tenantId)
            ->where('user_id', $userId)
            ->find($id);

        if (! $order) {
            throw new ModelNotFoundException(__('order::app.errors.not-found'));
        }

        return $order->load(['items', 'addresses', 'statusHistory', 'notes']);
    }

    // ---------------------------------------------------------------------
    // Notes
    // ---------------------------------------------------------------------

    public function addNote(Order $order, string $body, bool $isInternal, mixed $actor): OrderNote
    {
        return $order->notes()->create([
            'tenant_id' => $order->tenant_id,
            'body' => $body,
            'is_internal' => $isInternal,
            'created_by_id' => $actor->id ?? $actor->getKey() ?? null,
            'created_by_type' => $actor->getMorphClass() ?? get_class($actor),
        ]);
    }

    // ---------------------------------------------------------------------
    // Webhook Stubs for 051-payment
    // ---------------------------------------------------------------------

    /**
     * Webhook-driven: confirm order after successful payment.
     * Wires tender capture, coupon redemption confirmation, inventory
     * reservation confirmation, and the status transition.
     */
    public function confirmOrder(Order $order): Order
    {
        $result = DB::transaction(function () use ($order): Order|\Throwable {
            $order = $this->lockOrder($order);
            if ($order->settlement_completed_at || $order->status === OrderStatus::REFUNDED) {
                return $order;
            }

            try {
                return DB::transaction(fn () => $this->settleLockedOrder($order));
            } catch (\Throwable $error) {
                // The savepoint rolls back all tender and inventory work. The
                // outer order lock keeps fulfillment behind the review marker.
                $order->refresh();
                if (! $order->settlement_review_at) {
                    $order->forceFill(['settlement_review_at' => now()])->save();
                    NotifyOrderSettlementReview::dispatch((int) $order->tenant_id, (int) $order->id)->onQueue('critical')->afterCommit();
                }

                return $error;
            }
        });

        if ($result instanceof \Throwable) {
            throw $result;
        }

        return $result;
    }

    private function settleLockedOrder(Order $order): Order
    {
        if ($order->status === OrderStatus::CANCELLED) {
            throw new \DomainException('Captured payment on a cancelled order requires reconciliation.');
        }
        if (in_array($order->payment_status, [PaymentStatus::REFUNDED, PaymentStatus::PARTIAL_REFUND], true)) {
            throw new \DomainException('Captured payment with subsequent refund activity requires reconciliation.');
        }
        $this->confirmInventory($order);
        $this->commitInternalTenders($order);
        if ($this->container->bound(FlashSaleAllocationInterface::class)) {
            $this->container->make(FlashSaleAllocationInterface::class)->captureForOrder((int) $order->tenant_id, (int) $order->id);
        }
        $order->forceFill([
            'settlement_completed_at' => now(),
            'settlement_review_at' => null,
            'payment_status' => in_array($order->payment_status, [PaymentStatus::REFUNDED, PaymentStatus::PARTIAL_REFUND], true)
                ? $order->payment_status : PaymentStatus::PAID,
        ])->save();

        // Transition to confirmed if still pending
        if ($order->status === OrderStatus::PENDING) {
            $order->forceFill([
                'status' => OrderStatus::CONFIRMED,
            ])->save();

            app(OrderOperationsProducerContext::class)->system(fn () => $order->statusHistory()->create([
                'tenant_id' => $order->tenant_id,
                'from_status' => OrderStatus::PENDING->value,
                'to_status' => OrderStatus::CONFIRMED->value,
                'comment' => 'Payment confirmed via webhook.',
                'changed_by_id' => null,
                'changed_by_type' => 'system',
                'created_at' => now(),
            ]));

            OrderConfirmed::dispatch($order);
        }

        return $order->fresh(['items', 'addresses', 'statusHistory']);
    }

    /**
     * Webhook-driven: fail order after payment failure.
     * Wires tender release, coupon release, inventory reservation release
     * (via handleCancellation) and the payment-status transition.
     */
    public function failOrder(Order $order, string $reason = ''): Order
    {
        return DB::transaction(function () use ($order, $reason): Order {
            $order = $this->lockOrder($order);

            // Idempotent: an order that is already terminal (cancelled, or
            // paid by a later successful attempt) is left untouched.
            if (in_array($order->status, [OrderStatus::CANCELLED, OrderStatus::REFUNDED], true)
                || $order->settlement_review_at || $order->settlement_completed_at
                || in_array($order->payment_status, [PaymentStatus::PAID, PaymentStatus::PARTIAL_REFUND, PaymentStatus::REFUNDED], true)) {
                return $order->fresh(['items', 'addresses', 'statusHistory']);
            }

            if ($this->hasPhysicalObligation($order)) {
                $order->forceFill(['payment_status' => PaymentStatus::FAILED])->save();
                Log::warning('Payment failed after dispatch.', ['tenant_id' => $order->tenant_id, 'order_id' => $order->id]);

                return $order;
            }

            $reason = $reason ?: 'Payment failed via webhook.';
            $from = $order->status;

            $this->releaseLoyaltyReservation($order, 'order-failed:'.$order->id);

            // A failed payment is a real cancellation: inventory, coupon and
            // tender holds are released below, so the order must not linger
            // as `pending` (a later retry could never re-decrement stock).
            // The invoice-level CancelInvoiceWhenAllOrdersCancelled listener
            // then cancels the umbrella invoice and PaymentService refuses
            // further attempts on it — the buyer checks out again.
            $order->forceFill([
                'status' => OrderStatus::CANCELLED,
                'payment_status' => PaymentStatus::FAILED,
            ])->save();

            app(OrderOperationsProducerContext::class)->noHandoff(fn () => app(OrderOperationsProducerContext::class)->system(fn () => $order->statusHistory()->create([
                'tenant_id' => $order->tenant_id,
                'from_status' => $from->value,
                'to_status' => OrderStatus::CANCELLED->value,
                'comment' => $reason,
                'changed_by_id' => null,
                'changed_by_type' => 'system',
                'created_at' => now(),
            ])));

            $this->handleCancellation($order, $reason);

            return $order->fresh(['items', 'addresses', 'statusHistory']);
        });
    }

    // ---------------------------------------------------------------------
    // Helpers
    // ---------------------------------------------------------------------

    public function prepareForDispatch(int $tenantId, int $orderId): void
    {
        DB::transaction(function () use ($tenantId, $orderId): void {
            $order = $this->orderRepository->lockedForMutation($tenantId, $orderId);
            if ($order->settlement_review_at || in_array($order->status, [OrderStatus::CANCELLED, OrderStatus::REFUNDED], true)) {
                throw new InvalidOrderStatusTransitionException($order->status, OrderStatus::SHIPPED, __('order::app.dispatch-blocked'));
            }
            if (! $this->container->make(FulfillmentPaymentPolicyInterface::class)->mayRelease($order)) {
                throw new InvalidOrderStatusTransitionException($order->status, OrderStatus::SHIPPED, __('order::app.dispatch-blocked'));
            }
            $this->commitInternalTenders($order);
            $this->commitDispatchStock($order);
        });
    }

    private function commitInternalTenders(Order $order): void
    {
        if ($order->internal_tenders_committed_at !== null || $order->settlement_completed_at !== null) {
            return;
        }
        $this->captureWalletTender($order);
        if (bccomp((string) ($order->gift_card_total ?? '0'), '0', 2) > 0) {
            $this->container->make(GiftCardServiceInterface::class)->consumeOrder((int) $order->tenant_id,
                (int) $order->id, 'order-confirmed:'.$order->id, (string) $order->gift_card_total);
        }
        $this->consumeLoyaltyReservation($order);
        $this->confirmCouponRedemptions($order);
        $order->forceFill(['internal_tenders_committed_at' => now()])->save();
    }

    public function mayCancel(Order $order, mixed $actor): bool
    {
        if (! $actor || $actor instanceof Admin || $order->settlement_review_at !== null
            || ! in_array($order->status, [OrderStatus::PENDING, OrderStatus::CONFIRMED, OrderStatus::PROCESSING], true)) {
            return false;
        }
        $ownsScope = match (true) {
            $actor instanceof TenantAdmin => (int) $actor->tenant_id === (int) $order->tenant_id,
            $actor instanceof VendorAdmin => (int) $actor->vendor_id === (int) $order->vendor_id,
            $actor instanceof User => (int) $actor->id === (int) $order->user_id,
            default => false,
        };
        if (! $ownsScope) {
            return false;
        }
        if ($order->status === OrderStatus::PROCESSING && ! $actor instanceof TenantAdmin) {
            return false;
        }

        return ! $this->hasPhysicalObligation($order) && ! $this->hasUnresolvedFlashPayment($order);
    }

    private function hasUnresolvedFlashPayment(Order $order): bool
    {
        if (! $this->hasFlashInvoiceAllocations($order)) {
            return false;
        }

        $state = $this->container->make(FlashSalePaymentState::class);

        return $state->isUnresolved((int) $order->tenant_id, (int) $order->invoice_id)
            || $state->codTermsAreFrozen((int) $order->tenant_id, (int) $order->invoice_id);
    }

    private function hasFlashInvoiceAllocations(Order $order): bool
    {
        if ($order->invoice_id === null || ! $this->container->bound(FlashSaleAllocationInterface::class)) {
            return false;
        }

        $tenantId = (int) $order->tenant_id;
        $orderIds = Order::query()->where('tenant_id', $tenantId)->where('invoice_id', $order->invoice_id)
            ->pluck('id')->map(fn ($id): int => (int) $id)->all();

        return $this->container->make(FlashSaleAllocationInterface::class)->hasHeldAllocations($tenantId, $orderIds);
    }

    private function hasPhysicalObligation(Order $order): bool
    {
        return $this->hasDispatched($order)
            || $this->container->make(PhysicalHandoffReadInterface::class)
                ->hasForOrder((int) $order->tenant_id, (int) $order->id);
    }

    private function hasDispatched(Order $order): bool
    {
        return in_array($order->status, [OrderStatus::SHIPPED, OrderStatus::DELIVERED, OrderStatus::REFUND_REQUESTED], true)
            || in_array($order->shipping_status, [ShippingStatus::SHIPPED, ShippingStatus::DELIVERED, ShippingStatus::RETURNED], true);
    }

    private function commitDispatchStock(Order $order): void
    {
        try {
            $this->confirmInventory($order);
            if (! $this->hasDispatched($order)) {
                $order->forceFill(['shipping_status' => ShippingStatus::SHIPPED])->save();
            }
        } catch (InsufficientStockException) {
            throw new InvalidOrderStatusTransitionException($order->status, OrderStatus::SHIPPED, __('order::app.stock-unavailable'));
        }
    }

    private function lockOrder(Order $order): Order
    {
        return $this->orderRepository->lockedForMutation((int) $order->tenant_id, (int) $order->getKey());
    }

    private function confirmInventory(Order $order): void
    {
        $inventory = $this->resolveInventoryService();
        $lines = $order->items()->orderBy('variant_id')->get()->groupBy('variant_id');
        $holds = InventoryReservation::query()->where('tenant_id', $order->tenant_id)
            ->where('referenceable_type', $order->getMorphClass())
            ->where('referenceable_id', $order->id)
            ->orderBy('id')->lockForUpdate()->get()->groupBy('variant_id');

        foreach ($lines as $variantId => $items) {
            if (! $variantId) {
                throw new \DomainException('An order line has no stock variant.');
            }
            $remaining = (int) $items->sum('quantity');
            $location = null;
            foreach ($holds->get($variantId, collect()) as $hold) {
                $location = $hold->location_id;
                if ($hold->status->isReleased()) {
                    continue;
                }
                $remaining -= $hold->quantity;
                if ($remaining < 0) {
                    throw new \DomainException('Inventory reservations exceed the ordered quantity.');
                }
                $inventory->confirmReservation($hold);
            }
            if ($remaining > 0) {
                $replacement = $inventory->reserve((int) $variantId, $remaining, $order, (int) $order->tenant_id, $location);
                $inventory->confirmReservation($replacement);
            }
        }
    }

    protected function resolveInventoryService(): InventoryServiceInterface
    {
        return $this->container->make(InventoryServiceInterface::class);
    }

    /**
     * Consume any active loyalty reservation on order confirmation. Resolved
     * through the container so Order has no hard dependency on the Loyalty
     * module; if Loyalty is disabled the call is skipped.
     */
    protected function consumeLoyaltyReservation(Order $order): void
    {
        if (! interface_exists(LoyaltyCheckoutInterface::class)) {
            return;
        }
        try {
            $order->loadMissing('items');
            $items = $order->items
                ->sortBy('id')
                ->values()
                ->map(fn ($item): array => [
                    'order_item_id' => (int) $item->id,
                    'vendor_id' => $item->vendor_id === null ? null : (int) $item->vendor_id,
                    'line_total' => (string) $item->line_total,
                    'quantity' => max(1, (int) $item->quantity),
                ])
                ->all();

            $result = $this->container->make(LoyaltyCheckoutInterface::class)
                ->consume(
                    (int) $order->tenant_id,
                    (int) $order->id,
                    'order-confirmed:'.$order->id,
                    $items,
                );
            if ($order->loyalty_discount_total !== null && bccomp($result->value, (string) $order->loyalty_discount_total, 2) !== 0) {
                throw new \DomainException('Loyalty commitment does not match the purchased discount.');
            }
        } catch (BindingResolutionException $error) {
            if (bccomp((string) ($order->loyalty_discount_total ?? '0'), '0', 2) > 0) {
                throw $error;
            }
        }
    }

    /**
     * Release any active loyalty reservation on order failure/cancellation.
     */
    protected function releaseLoyaltyReservation(Order $order, string $idempotencyKey): void
    {
        if (! interface_exists(LoyaltyCheckoutInterface::class)) {
            return;
        }
        try {
            $this->container->make(LoyaltyCheckoutInterface::class)
                ->releaseOrder((int) $order->tenant_id, (int) $order->id, $idempotencyKey);
        } catch (BindingResolutionException) {
            // Loyalty module is disabled; cancellation remains available.
        }
    }

    protected function captureWalletTender(Order $order): void
    {
        if (bccomp((string) ($order->wallet_total ?? '0.00'), '0.00', 2) <= 0) {
            return;
        }

        $order->loadMissing('items');
        // order_items.line_total is already the customer-paid,
        // tax-inclusive amount (see Refund\App\Services\RefundService)
        // — do not add tax_amount again here.
        $items = $order->items->sortBy('id')->values()->map(fn ($item): array => [
            'order_item_id' => (int) $item->id,
            'vendor_id' => $item->vendor_id === null ? null : (int) $item->vendor_id,
            'line_amount' => (string) $item->line_total,
            'quantity' => max(1, (int) $item->quantity),
        ])->all();
        $allocationBasis = '0.00';
        foreach ($items as $item) {
            $allocationBasis = bcadd($allocationBasis, $item['line_amount'], 2);
        }
        if ($items !== [] && bccomp($allocationBasis, (string) $order->wallet_total, 2) < 0) {
            $last = array_key_last($items);
            $items[$last]['line_amount'] = bcadd(
                $items[$last]['line_amount'],
                bcsub((string) $order->wallet_total, $allocationBasis, 2),
                2,
            );
        }

        $captured = $this->container->make(WalletCheckoutInterface::class)->capture(new WalletCaptureData(
            tenantId: (int) $order->tenant_id,
            orderId: (int) $order->id,
            currencyId: (int) $order->currency_id,
            idempotencyKey: 'order-confirmed:'.(int) $order->id,
            items: $items,
            correlationId: 'order:'.(int) $order->id,
        ));
        if (bccomp($captured->capturedAmount, (string) $order->wallet_total, 2) !== 0) {
            throw new \DomainException('Wallet commitment does not match the purchased tender.');
        }

    }

    protected function releaseWalletTender(Order $order, string $reason): void
    {
        try {
            $this->container->make(WalletCheckoutInterface::class)->releaseOrder(new WalletOrderReleaseData(
                tenantId: (int) $order->tenant_id,
                orderId: (int) $order->id,
                idempotencyKey: $reason.':'.(int) $order->id,
                reason: $reason,
            ));
        } catch (BindingResolutionException) {
            // Wallet module is disabled.
        }
    }

    // ---------------------------------------------------------------------
    // Export (stub — queued job will be wired when export infrastructure is built)
    // ---------------------------------------------------------------------

    /**
     * Export orders matching the given filters.
     * Dispatches a queued job on the 'exports' queue and returns the job ID.
     *
     * For MVP this is a stub — it generates a UUID as a placeholder job ID
     * and logs the requested filters. Once the export-jobs infrastructure
     * (Core's export_jobs table + ExportJob model + queued ExportOrdersJob)
     * is built, this method will dispatch a real queued job.
     *
     * `$chunkSize` is required by BaseServiceInterface::export() and must stay
     * in the signature even though the stub does not act on it — omitting it
     * makes the whole application fail to boot. It is logged so the requested
     * value is not silently lost, and will be passed to the queued job once
     * the real export infrastructure lands.
     *
     * @param  array<string, mixed>  $filters
     * @return string The dispatched job's ID (for polling/tracking).
     */
    public function export(array $filters = [], int $chunkSize = 1000): string
    {
        $jobId = (string) Str::uuid();

        Log::info('Order export requested (stub).', [
            'job_id' => $jobId,
            'filters' => $filters,
            'chunk_size' => $chunkSize,
        ]);

        // TODO: Wire to a real queued ExportOrdersJob when export infrastructure is ready.
        // $job = \Modules\Order\App\Jobs\ExportOrdersJob::dispatch($filters);
        // return $job->uuid();

        return $jobId;
    }
}
