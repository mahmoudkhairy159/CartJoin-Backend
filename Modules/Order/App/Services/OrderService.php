<?php

declare(strict_types=1);

namespace Modules\Order\App\Services;

use App\Contracts\Tenancy\TenantContextInterface;
use App\Support\ApiPagination;
use Illuminate\Contracts\Container\BindingResolutionException;
use Illuminate\Contracts\Container\Container;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Modules\Admin\App\Models\Admin;
use Modules\BaseModule\App\Repositories\CustomBaseRepository;
use Modules\BaseModule\App\Services\BaseService;
use Modules\Coupon\App\Contracts\CouponRedemptionServiceInterface;
use Modules\Coupon\App\Enums\CouponRedemptionStatus;
use Modules\Coupon\App\Models\CouponRedemption;
use Modules\FlashSale\App\Contracts\FlashSaleAllocationInterface;
use Modules\GiftCard\App\Contracts\GiftCardServiceInterface;
use Modules\GiftCard\App\Exceptions\GiftCardCaptureException;
use Modules\GiftCard\App\Services\GiftCardService;
use Modules\Inventory\App\Contracts\InventoryServiceInterface;
use Modules\Inventory\App\Exceptions\InsufficientStockException;
use Modules\Inventory\App\Models\InventoryReservation;
use Modules\Loyalty\App\Contracts\LoyaltyCheckoutInterface;
use Modules\Order\App\Contracts\CarrierBookingHoldInterface;
use Modules\Order\App\Contracts\FulfillmentPaymentPolicyInterface;
use Modules\Order\App\Contracts\OrderAmendmentGuardInterface;
use Modules\Order\App\Contracts\OrderExportServiceInterface;
use Modules\Order\App\Contracts\OrderServiceInterface;
use Modules\Order\App\Contracts\PaidOrderItemBasisInterface;
use Modules\Order\App\Contracts\PhysicalHandoffReadInterface;
use Modules\Order\App\Enums\OrderStatus;
use Modules\Order\App\Enums\PaymentStatus;
use Modules\Order\App\Enums\ShippingStatus;
use Modules\Order\App\Events\OrderCancelled;
use Modules\Order\App\Events\OrderConfirmed;
use Modules\Order\App\Events\OrderDelivered;
use Modules\Order\App\Events\OrderStatusChanged;
use Modules\Order\App\Exceptions\InvalidOrderStatusTransitionException;
use Modules\Order\App\Jobs\NotifyOrderSettlementReview;
use Modules\Order\App\Jobs\RefundCancelledOrders;
use Modules\Order\App\Jobs\RetryOrderSettlements;
use Modules\Order\App\Models\Order;
use Modules\Order\App\Models\OrderNote;
use Modules\Order\App\Repositories\OrderItemRepository;
use Modules\Order\App\Repositories\OrderRepository;
use Modules\Payment\App\Services\FlashSalePaymentState;
use Modules\Refund\App\Contracts\RefundServiceInterface;
use Modules\TenantAdmin\App\Models\TenantAdmin;
use Modules\Tenant\App\Contracts\BranchStaffAccessInterface;
use Modules\User\App\Models\User;
use Modules\VendorAdmin\App\Models\VendorAdmin;
use Modules\Wallet\App\Contracts\WalletCaptureRecoveryInterface;
use Modules\Wallet\App\Contracts\WalletCheckoutInterface;
use Modules\Wallet\App\DTOs\Checkout\WalletCaptureData;
use Modules\Wallet\App\DTOs\Checkout\WalletOrderReleaseData;
use Modules\Wallet\App\Exceptions\WalletException;
use Modules\Wallet\App\Exceptions\WalletStateConflictException;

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
            if ($actor instanceof TenantAdmin && request()->routeIs('tenant-api.orders.*')) {
                $actor = $this->authorizeTenantOrderWrite($order, $actor, request()->routeIs('tenant-api.orders.cancel') ? 'orders.cancel' : 'orders.update_status');
                abort_if($to === OrderStatus::CANCELLED && ! $actor->hasPermission('orders.cancel'), 403);
            }
            $from = $order->status;
            $this->guardTransition($from, $to);
            $this->guardCancellation($from, $to, $actor);
            if ($order->is_gift_card_purchase && in_array($to, [OrderStatus::PROCESSING, OrderStatus::SHIPPED, OrderStatus::DELIVERED], true)) {
                throw new InvalidOrderStatusTransitionException($from, $to, __('order::app.dispatch-blocked'));
            }
            if ($order->is_gift_card_purchase && $to === OrderStatus::CANCELLED) {
                throw new InvalidOrderStatusTransitionException($from, $to, __('giftcard::purchase.cancelled_through_refund'));
            }
            if ($to === OrderStatus::CANCELLED && $this->hasPendingOrderAmendment($order)) {
                throw new InvalidOrderStatusTransitionException($from, $to, __('order::amendments.not-editable'));
            }
            if ($to === OrderStatus::CANCELLED && ($this->hasPhysicalObligation($order) || $this->hasCarrierBooking($order))) {
                throw new InvalidOrderStatusTransitionException($from, $to, __('order::app.already-dispatched'));
            }
            if ($to === OrderStatus::CANCELLED && $this->hasUnresolvedFlashPayment($order)) {
                throw new InvalidOrderStatusTransitionException($from, $to, __('invoice::app.checkout.flash-payment-pending'));
            }
            if ($to === OrderStatus::CANCELLED && $this->hasUnresolvedInvoicePayment($order)) {
                throw new InvalidOrderStatusTransitionException($from, $to, __('payment::app.payment-attempt-unresolved'));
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
                OrderStatus::CANCELLED => $this->handleCancellation($order, $comment ?? ''),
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
     */
    protected function handleCancellation(Order $order, string $reason = ''): void
    {
        // The caller's instance may predate a payment webhook that landed
        // after it was loaded — re-read payment_status/refunded_total so
        // the auto-refund decision below is made on current data.
        $order->refresh();
        $this->doReleaseHolds($order, 'order-cancelled:'.$order->id, $order->payment_status);
        if ($order->invoice_id !== null) {
            $state = $this->container->make(FlashSalePaymentState::class);
            $state->cancelUnfundedBankAttempts((int) $order->tenant_id, (int) $order->invoice_id);
            $state->reconcileUncollectedCod($order);
        }

        // Paid order → automatic refund of whatever has not been refunded
        // yet. Runs after commit (gateway call) and never breaks cancellation.
        $this->recordCancellationRefund($order);

        OrderCancelled::dispatch($order, $reason);
    }

    /**
     * BE-3: release an order's stock, wallet, gift-card, loyalty, coupon and
     * flash-sale holds through the exact release paths cancellation uses —
     * WITHOUT cancelling the order or firing OrderCancelled. The expiry
     * sweeper calls this when a hosted attempt lapses: the invoice stays
     * payable (the buyer may retry), so the order keeps its open state while
     * nothing of the buyer's money or stock stays locked behind it. Every
     * release is idempotent; a later capture re-reserves missing stock
     * (OrderService::confirmInventory) and settles tenders with a review
     * marker when a hold no longer exists.
     */
    public function releasePaymentHolds(Order $order, string $reason): Order
    {
        // The caller's instance may predate a payment webhook that landed
        // after it was loaded — re-read payment_status so the flash-sale
        // branch below is made on current data.
        $order->refresh();
        $this->doReleaseHolds($order, $reason, $order->payment_status);

        return $order->fresh(['items', 'addresses', 'statusHistory']);
    }

    protected function doReleaseHolds(Order $order, string $reason, PaymentStatus $paymentStatus): void
    {
        if ($this->container->bound(FlashSaleAllocationInterface::class)) {
            $allocations = $this->container->make(FlashSaleAllocationInterface::class);
            if (in_array($paymentStatus, [PaymentStatus::PAID, PaymentStatus::PARTIAL_REFUND, PaymentStatus::REFUNDED], true)) {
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
            } elseif ($reservation->status->isConfirmed()) {
                $inventory->compensateConfirmedReservation($reservation, 'order-cancel:'.$order->id);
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
        $this->releaseLoyaltyReservation($order, $reason);
        $this->releaseWalletTender($order, 'order-cancelled');
    }

    /**
     * Persist work with the cancellation. The immediate queue dispatch is an
     * optimization and the scheduled sweeper recovers missed dispatches.
     */
    protected function recordCancellationRefund(Order $order): void
    {
        if (! in_array($order->payment_status, [PaymentStatus::PAID, PaymentStatus::PARTIAL_REFUND], true)) {
            return;
        }

        if ($order->cancellation_refund_requested_at !== null) {
            return;
        }

        $order->forceFill([
            'cancellation_refund_requested_at' => now(),
            'cancellation_refund_retry_at' => now(),
        ])->save();
        RefundCancelledOrders::dispatch((int) $order->tenant_id, (int) $order->id)->afterCommit();
    }

    public function recordLateCancellationCapture(Order $order, string $capturedExternalAmount): void
    {
        if (bccomp($capturedExternalAmount, '0.00', 2) <= 0) {
            return;
        }

        DB::transaction(function () use ($order, $capturedExternalAmount): void {
            $order = $this->lockOrder($order);
            if ($order->status !== OrderStatus::CANCELLED || $order->cancellation_refund_requested_at !== null
                || $this->hasPhysicalObligation($order)) {
                return;
            }
            $order->forceFill([
                'late_cancellation_capture_amount' => $capturedExternalAmount,
                'cancellation_refund_requested_at' => now(),
                'cancellation_refund_retry_at' => now(),
            ])->save();
            RefundCancelledOrders::dispatch((int) $order->tenant_id, (int) $order->id)->afterCommit();
        });
    }

    protected function confirmCouponRedemptions(Order $order): void
    {
        // Invoice payment settles the coupon for the whole checkout.
        if ($order->invoice_id !== null || ! $this->container->bound(CouponRedemptionServiceInterface::class)) {
            return;
        }

        $service = $this->container->make(CouponRedemptionServiceInterface::class);
        foreach ($this->pendingOrderCouponRedemptions($order) as $redemption) {
            $service->confirm($redemption);
        }
    }

    protected function releaseCouponRedemptions(Order $order): void
    {
        // Invoice cancellation evaluates all children after their commits.
        if ($order->invoice_id !== null
            || ! $this->container->bound(CouponRedemptionServiceInterface::class)
            || in_array($order->payment_status, [PaymentStatus::PAID, PaymentStatus::PARTIAL_REFUND, PaymentStatus::REFUNDED], true)) {
            return;
        }

        $service = $this->container->make(CouponRedemptionServiceInterface::class);
        foreach ($this->pendingOrderCouponRedemptions($order) as $redemption) {
            $service->release($redemption);
        }
    }

    /** @return Collection<int, CouponRedemption> */
    private function pendingOrderCouponRedemptions(Order $order): Collection
    {
        return CouponRedemption::query()->where('tenant_id', $order->tenant_id)
            ->where('order_id', $order->id)->whereNull('invoice_id')
            ->where('status', CouponRedemptionStatus::PENDING->value)
            ->orderBy('coupon_id')->orderBy('id')->get();
    }

    // ---------------------------------------------------------------------
    // Query Scopes
    // ---------------------------------------------------------------------

    public function listForAdmin(array $filters, ?string $sortBy, string $sortDirection, int $perPage): LengthAwarePaginator
    {
        return $this->orderRepository->listForAdmin($filters, $sortBy, $sortDirection, $perPage);
    }

    public function listForTenant(int $tenantId, array $filters = [], int $perPage = 15): LengthAwarePaginator
    {
        return $this->orderRepository->listForTenant($tenantId, $filters, $perPage);
    }

    public function findOneForTenant(int $tenantId, int $id): Order
    {
        $order = $this->orderRepository->findForTenantStaff($tenantId, $id);

        return $order->load(['user', 'vendor', 'items', 'addresses', 'statusHistory', 'notes']);
    }

    public function findForConfirmation(int $id, ?int $tenantId): Order
    {
        return $this->orderRepository->findForConfirmation($id, $tenantId);
    }

    /**
     * Vendor-scoped list for the `vendor-api` surface.
     *
     * The repository scopes both the headers and the aggregate lines to the vendor workspace.
     */
    public function listForVendor(int $tenantId, int $vendorId, array $filters = [], int $perPage = 15): LengthAwarePaginator
    {
        return $this->orderRepository->listForVendor($tenantId, $vendorId, $filters, $perPage);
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
            ->paginate(ApiPagination::limit($perPage));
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
        return DB::transaction(function () use ($order, $body, $isInternal, $actor): OrderNote {
            if ($actor instanceof TenantAdmin && request()->routeIs('tenant-api.orders.*')) {
                $order = $this->lockOrder($order);
                $actor = $this->authorizeTenantOrderWrite($order, $actor, 'orders.add_note');
            }

            return $order->notes()->create([
                'tenant_id' => $order->tenant_id,
                'body' => $body,
                'is_internal' => $isInternal,
                'created_by_id' => $actor->id ?? $actor->getKey() ?? null,
                'created_by_type' => $actor->getMorphClass() ?? get_class($actor),
            ]);
        }, 3);
    }

    private function authorizeTenantOrderWrite(Order $order, TenantAdmin $actor, string $permission): TenantAdmin
    {
        $staff = TenantAdmin::query()->where('tenant_id', $order->tenant_id)->where('is_active', 1)->where('blocked', 0)
            ->whereNull('deleted_by_user_at')->findOrFail($actor->id);
        $allowed = app(BranchStaffAccessInterface::class)->branchIdsForActor($staff);
        abort_if($allowed !== null && ! in_array($order->tenant_branch_id, $allowed, true), 404);
        abort_unless($staff->hasPermission($permission), 403);

        return $staff;
    }

    // ---------------------------------------------------------------------
    // Webhook Stubs for 051-payment
    // ---------------------------------------------------------------------

    /**
     * Webhook-driven: confirm order after successful payment.
     * Wires tender capture, coupon redemption confirmation, inventory
     * reservation confirmation, and the status transition.
     */
    public function confirmOrder(Order $order, bool $fromRecovery = false): Order
    {
        $result = DB::transaction(function () use ($order, $fromRecovery): Order|\Throwable {
            $order = $this->lockOrder($order);
            if ($order->settlement_completed_at || $order->status === OrderStatus::REFUNDED) {
                return $order;
            }

            $hasInternalTender = bccomp((string) $order->wallet_total, '0', 2) > 0
                || bccomp((string) ($order->gift_card_total ?? '0'), '0', 2) > 0;
            if (($fromRecovery && $hasInternalTender && $order->payment_status !== PaymentStatus::PAID)
                || $order->wallet_settlement_blocked_at !== null || $order->wallet_settlement_retry_at?->isFuture()
                || $order->gift_card_settlement_blocked_at !== null || $order->gift_card_settlement_retry_at?->isFuture()) {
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

                if ($error instanceof WalletException) {
                    $code = $error->getErrorCode();
                    $attempts = (int) $order->wallet_settlement_attempts + 1;
                    $terminal = $attempts >= 5 || in_array($code, [
                        'wallet-not-found', 'wallet-hold-expired', 'wallet-hold-terminal', 'wallet-tender-mismatch',
                        'wallet-currency-mismatch', 'wallet-idempotency-conflict', 'wallet-held-projection-mismatch', 'wallet-refund-in-progress',
                    ], true);
                    $order->forceFill([
                        'wallet_settlement_error' => $code,
                        'wallet_settlement_attempts' => $attempts,
                        'wallet_settlement_retry_at' => $terminal ? null : now()->addMinutes(5 * (2 ** ($attempts - 1))),
                        'wallet_settlement_blocked_at' => $terminal ? now() : null,
                    ])->save();
                    $this->container->make(WalletCaptureRecoveryInterface::class)->recordFailedCapture(
                        (int) $order->tenant_id, (int) $order->id, $order->user_id === null ? null : (int) $order->user_id,
                        (int) $order->currency_id, $code,
                    );
                }
                if ($error instanceof GiftCardCaptureException) {
                    $attempts = min(255, (int) $order->gift_card_settlement_attempts + 1);
                    $terminal = $attempts >= 5 || in_array($error->reason, [
                        'reservation_expired', 'reservation_not_active', 'reservation_without_order', 'capture_amount_mismatch',
                    ], true);
                    $order->forceFill([
                        'gift_card_settlement_error' => $error->reason,
                        'gift_card_settlement_attempts' => $attempts,
                        'gift_card_settlement_retry_at' => $terminal ? null : now()->addMinutes(5 * (2 ** ($attempts - 1))),
                        'gift_card_settlement_blocked_at' => $terminal ? now() : null,
                    ])->save();
                }

                return $error;
            }
        });

        if ($result instanceof \Throwable) {
            throw $result;
        }

        return $result;
    }

    public function retryWalletSettlement(int $tenantId, int $orderId, int $expectedAttempts, string $reason, TenantAdmin $actor): Order
    {
        return DB::transaction(function () use ($tenantId, $orderId, $expectedAttempts, $reason, $actor): Order {
            $order = $this->orderRepository->lockedForMutation($tenantId, $orderId);
            abort_unless($order->payment_status === PaymentStatus::PAID && $order->wallet_settlement_blocked_at !== null
                && $order->settlement_review_at !== null && $order->settlement_completed_at === null
                && ! in_array($order->status, [OrderStatus::CANCELLED, OrderStatus::REFUNDED], true)
                && $order->wallet_settlement_attempts === $expectedAttempts, 409, __('order::app.settlement-review'));
            $order->forceFill(['wallet_settlement_blocked_at' => null, 'wallet_settlement_retry_at' => now()])->save();
            $this->addNote($order, __('order::app.wallet-settlement-retry-note', ['reason' => $reason]), true, $actor);
            RetryOrderSettlements::dispatch($tenantId, $orderId)->onQueue('critical')->afterCommit();

            return $order;
        }, 3);
    }

    public function retryGiftCardSettlement(int $tenantId, int $orderId, int $expectedAttempts, string $reason, TenantAdmin $actor): Order
    {
        return DB::transaction(function () use ($tenantId, $orderId, $expectedAttempts, $reason, $actor): Order {
            $order = $this->orderRepository->lockedForMutation($tenantId, $orderId);
            abort_unless($order->payment_status === PaymentStatus::PAID && $order->gift_card_settlement_blocked_at !== null
                && $order->settlement_review_at !== null && $order->settlement_completed_at === null
                && ! in_array($order->status, [OrderStatus::CANCELLED, OrderStatus::REFUNDED], true)
                && $order->gift_card_settlement_attempts === $expectedAttempts, 409, __('order::app.settlement-review'));
            $order->forceFill(['gift_card_settlement_blocked_at' => null, 'gift_card_settlement_retry_at' => now()])->save();
            $this->addNote($order, __('giftcard::staff.settlement_retry_note', ['reason' => GiftCardService::safeReason($reason)]), true, $actor);
            RetryOrderSettlements::dispatch($tenantId, $orderId)->onQueue('critical')->afterCommit();

            return $order;
        }, 3);
    }

    private function settleLockedOrder(Order $order): Order
    {
        if ($order->status === OrderStatus::CANCELLED) {
            throw new \DomainException('Captured payment on a cancelled order requires reconciliation.');
        }
        if (in_array($order->payment_status, [PaymentStatus::REFUNDED, PaymentStatus::PARTIAL_REFUND], true)) {
            throw new \DomainException('Captured payment with subsequent refund activity requires reconciliation.');
        }
        if (bccomp((string) $order->wallet_total, '0', 2) > 0
            && $this->container->make(RefundServiceInterface::class)->blocksWalletSettlement((int) $order->tenant_id, (int) $order->id)) {
            throw WalletStateConflictException::forCode('wallet-refund-in-progress', 'wallet::app.wallet-recovery-required');
        }
        if ($order->internal_tenders_committed_at !== null) {
            // A COD dispatch may already have spent the wallet; verify that receipt before settling.
            $this->captureWalletTender($order);
        }
        $this->confirmInventory($order);
        $this->commitInternalTenders($order);
        if ($this->container->bound(FlashSaleAllocationInterface::class)) {
            $this->container->make(FlashSaleAllocationInterface::class)->captureForOrder((int) $order->tenant_id, (int) $order->id);
        }
        $this->confirmCouponRedemptions($order);
        $order->forceFill([
            'settlement_completed_at' => now(),
            'wallet_settlement_blocked_at' => null,
            'wallet_settlement_error' => null,
            'wallet_settlement_retry_at' => null,
            'gift_card_settlement_blocked_at' => null,
            'gift_card_settlement_error' => null,
            'gift_card_settlement_retry_at' => null,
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

            app(\Modules\Webhook\App\Contracts\WebhookPublicationInterface::class)
                ->record(new OrderStatusChanged($order, OrderStatus::PENDING, OrderStatus::CONFIRMED, null));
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

            app(\Modules\Webhook\App\Contracts\WebhookPublicationInterface::class)
                ->record(new OrderStatusChanged($order, $from, OrderStatus::CANCELLED, null));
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
            if ($order->is_gift_card_purchase || $order->settlement_review_at || $this->hasPendingOrderAmendment($order)
                || in_array($order->status, [OrderStatus::CANCELLED, OrderStatus::REFUNDED], true)) {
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
        $order->forceFill(['internal_tenders_committed_at' => now()])->save();
    }

    public function mayCancel(Order $order, mixed $actor): bool
    {
        return $this->canRequestCancellation($order, $actor) && ! $this->hasPendingOrderAmendment($order)
            && ! $this->hasPhysicalObligation($order) && ! $this->hasCarrierBooking($order)
            && ! $this->hasUnresolvedInvoicePayment($order);
    }

    public function cancellationFlags(Collection $orders, mixed $actor): array
    {
        $flags = $orders->mapWithKeys(static fn (Order $order): array => [$order->id => false])->all();
        $eligible = $orders->filter(fn (Order $order): bool => $this->canRequestCancellation($order, $actor)
            && ! $this->hasDispatched($order));

        foreach ($eligible->groupBy('tenant_id') as $tenantId => $tenantOrders) {
            $tenantId = (int) $tenantId;
            $orderIds = $tenantOrders->pluck('id')->all();
            $invoiceIds = $tenantOrders->pluck('invoice_id')->filter()->unique()->values()->all();
            $blocked = [
                ...$this->container->make(OrderAmendmentGuardInterface::class)->ordersWithPendingQuantityReduction($tenantId, $orderIds),
                ...$this->container->make(PhysicalHandoffReadInterface::class)->ordersWithHandoff($tenantId, $orderIds),
                ...($this->container->bound(CarrierBookingHoldInterface::class)
                    ? $this->container->make(CarrierBookingHoldInterface::class)->ordersWithBooking($tenantId, $orderIds) : []),
            ];
            $blockedOrders = array_fill_keys($blocked, true);
            $blockedInvoices = array_fill_keys($this->container->make(FlashSalePaymentState::class)
                ->invoicesBlockingCancellation($tenantId, $invoiceIds), true);

            foreach ($tenantOrders as $order) {
                $flags[$order->id] = ! isset($blockedOrders[$order->id]) && ! isset($blockedInvoices[$order->invoice_id]);
            }
        }

        return $flags;
    }

    private function canRequestCancellation(Order $order, mixed $actor): bool
    {
        if ($order->is_gift_card_purchase) {
            return false;
        }
        if (! $actor || $actor instanceof Admin || $order->settlement_review_at !== null
            || ! in_array($order->status, [OrderStatus::PENDING, OrderStatus::CONFIRMED, OrderStatus::PROCESSING], true)) {
            return false;
        }
        $ownsScope = match (true) {
            $actor instanceof TenantAdmin => (int) $actor->tenant_id === (int) $order->tenant_id && $actor->hasPermission('orders.cancel'),
            $actor instanceof VendorAdmin => (int) $actor->vendor_id === (int) $order->vendor_id,
            $actor instanceof User => (int) $actor->id === (int) $order->user_id,
            default => false,
        };

        return $ownsScope && ($order->status !== OrderStatus::PROCESSING || $actor instanceof TenantAdmin);
    }

    private function hasUnresolvedInvoicePayment(Order $order): bool
    {
        if ($order->invoice_id === null) {
            return false;
        }

        $state = $this->container->make(FlashSalePaymentState::class);

        return $state->isUnresolved((int) $order->tenant_id, (int) $order->invoice_id)
            || $state->codTermsAreFrozen((int) $order->tenant_id, (int) $order->invoice_id);
    }

    private function hasPendingOrderAmendment(Order $order): bool
    {
        return $this->container->make(OrderAmendmentGuardInterface::class)
            ->hasPendingQuantityReduction((int) $order->tenant_id, (int) $order->id);
    }

    private function hasCarrierBooking(Order $order): bool
    {
        return $this->container->bound(CarrierBookingHoldInterface::class)
            && $this->container->make(CarrierBookingHoldInterface::class)->forOrder((int) $order->tenant_id, (int) $order->id);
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
        if ($order->is_gift_card_purchase) {
            return;
        }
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
        try {
            $basis = $this->container->make(PaidOrderItemBasisInterface::class)
                ->forOrder((int) $order->tenant_id, (int) $order->id);
        } catch (\DomainException $exception) {
            report($exception);
            throw WalletStateConflictException::forCode('wallet-tender-mismatch', 'wallet::app.wallet-tender-mismatch');
        }
        $purchased = $order->items->keyBy('id');
        $items = [];
        foreach ($basis->items as $line) {
            if (bccomp($line->paidGross, '0', 2) > 0) {
                $items[] = [
                    'order_item_id' => $line->orderItemId,
                    'vendor_id' => $purchased->get($line->orderItemId)->vendor_id,
                    'line_amount' => $line->paidGross,
                    'quantity' => $line->quantity,
                ];
            }
        }
        if (bccomp($basis->paidShipping, '0', 2) > 0) {
            $items[] = ['component' => 'shipping', 'line_amount' => $basis->paidShipping];
        }

        try {
            $captured = $this->container->make(WalletCheckoutInterface::class)->capture(new WalletCaptureData(
                tenantId: (int) $order->tenant_id,
                orderId: (int) $order->id,
                currencyId: (int) $order->currency_id,
                idempotencyKey: 'order-confirmed:'.(int) $order->id,
                items: $items,
                fromPurchasedOrder: true,
                requireExistingCapture: $order->internal_tenders_committed_at !== null,
                correlationId: 'order:'.(int) $order->id,
            ));
        } catch (WalletException $exception) {
            throw $exception;
        } catch (\Throwable $exception) {
            report($exception);
            throw WalletStateConflictException::forCode('wallet-capture-unavailable', 'wallet::app.wallet-recovery-required');
        }
        if (bccomp($captured->capturedAmount, (string) $order->wallet_total, 2) !== 0) {
            throw WalletStateConflictException::forCode('wallet-tender-mismatch', 'wallet::app.wallet-tender-mismatch');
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

    /**
     * Keep the base service entry point backed by the same private export queue.
     */
    public function export(array $filters = [], int $chunkSize = 1000): string
    {
        $job = $this->container->make(OrderExportServiceInterface::class)->request(
            (int) $this->container->make(TenantContextInterface::class)->id(),
            (int) auth('tenant-api')->id(),
            $filters,
        );

        return $job['job_id'];
    }
}
