<?php

declare(strict_types=1);

namespace Modules\OrderReturn\App\Services;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Modules\Inventory\App\Contracts\InventoryServiceInterface;
use Modules\Inventory\App\Enums\InventoryReservationStatus;
use Modules\Inventory\App\Exceptions\InsufficientStockException;
use Modules\Inventory\App\Models\InventoryLocation;
use Modules\Inventory\App\Models\InventoryReservation;
use Modules\Loyalty\App\Contracts\LoyaltyRefundInterface;
use Modules\Loyalty\App\DTOs\RefundItemData;
use Modules\Loyalty\App\DTOs\SuccessfulRefundData;
use Modules\Order\App\Contracts\OrderReplacementInterface;
use Modules\Order\App\Contracts\OrderRepositoryInterface;
use Modules\Order\App\Contracts\PaidOrderItemBasisInterface;
use Modules\Order\App\Enums\PaymentStatus as OrderPaymentStatus;
use Modules\Order\App\Exceptions\ReplacementUnavailable;
use Modules\Order\App\Models\Order;
use Modules\Order\App\Models\OrderItem;
use Modules\OrderReturn\App\Contracts\ReturnItemRepositoryInterface;
use Modules\OrderReturn\App\Contracts\ReturnPickupWorkReadInterface;
use Modules\OrderReturn\App\Contracts\ReturnPolicyServiceInterface;
use Modules\OrderReturn\App\Contracts\ReturnRequestRepositoryInterface;
use Modules\OrderReturn\App\Contracts\ReturnServiceInterface;
use Modules\OrderReturn\App\Enums\ReturnItemCondition;
use Modules\OrderReturn\App\Enums\ReturnRefundMethod;
use Modules\OrderReturn\App\Enums\ReturnRefundProgress;
use Modules\OrderReturn\App\Enums\ReturnStatus;
use Modules\OrderReturn\App\Enums\VendorReturnRecommendation;
use Modules\OrderReturn\App\Events\ReturnStatusChanged;
use Modules\OrderReturn\App\Exceptions\InvalidReturnStatusTransitionException;
use Modules\OrderReturn\App\Exceptions\ReturnIneligibleException;
use Modules\OrderReturn\App\Models\ReturnItem;
use Modules\OrderReturn\App\Models\ReturnRequest;
use Modules\OrderReturn\App\Models\ReturnShipment;
use Modules\OrderReturn\App\Models\ReturnStatusHistory;
use Modules\Refund\App\Contracts\RefundServiceInterface;
use Modules\Refund\App\Enums\RefundStatus;
use Modules\Tenant\App\Models\Tenant;
use Modules\TenantAdmin\App\Models\TenantAdmin;
use Modules\Wallet\App\Contracts\WalletRefundInterface;
use Modules\Webhook\App\Contracts\WebhookPublicationInterface;
use Throwable;

/**
 * The return/RMA lifecycle.
 *
 * Two rules shape this class and are worth stating once:
 *
 *   1. **No money arithmetic lives here** (REQ-053-005). The refundable
 *      figure is computed by Refund, in Refund, from the inspected
 *      quantities this service hands over. There is no bcmath in this file
 *      and no way for a caller to supply an amount.
 *   2. **status is written in exactly one place** — transition() — under a
 *      row lock, against ReturnStatus' declarative table, always writing a
 *      history row (REQ-053-002).
 */
class ReturnService implements ReturnServiceInterface
{
    public function __construct(private readonly OrderRepositoryInterface $orders,
        protected readonly ReturnRequestRepositoryInterface $returnRequestRepository,
        protected readonly ReturnItemRepositoryInterface $returnItemRepository,
        protected readonly ReturnPolicyServiceInterface $policy,
        // Both are real, always-bound implementations today (049 and 052);
        // no lazy container resolution or FeatureUnavailable dance.
        protected readonly InventoryServiceInterface $inventory,
        protected readonly RefundServiceInterface $refunds,
    ) {}

    // ------------------------------------------------------------------
    // Eligibility (REQ-053-001, 009, 010, 011)
    // ------------------------------------------------------------------

    public function checkEligibility(Order $order, array $lines, int $tenantId): array
    {
        if ((int) $order->tenant_id !== $tenantId) {
            throw new ModelNotFoundException;
        }
        $deliveries = $this->policy->deliveredLines($order);
        $windowDays = $this->policy->getReturnWindowDays($tenantId);
        $deliveredAt = collect($deliveries)->collapse()->max('delivered_at');
        $expiresAt = $deliveredAt?->copy()->addDays($windowDays)->endOfDay();
        $reasons = [];
        if ($order->isReplacement()) {
            $reasons[] = 'replacement_requires_support';
        }

        // An unpaid order has nothing to refund; returning it is a
        // cancellation, which is Order's concern, not this module's.
        if (! in_array($order->payment_status, [
            OrderPaymentStatus::PAID,
            OrderPaymentStatus::PARTIAL_REFUND,
        ], true)) {
            $reasons[] = 'order_not_paid';
        }

        if ($deliveredAt === null) {
            $reasons[] = 'order_not_delivered';
        } elseif ($expiresAt !== null && now()->greaterThan($expiresAt)) {
            $reasons[] = 'window_expired';
        }

        $orderItems = OrderItem::with('product')
            ->where('order_id', $order->id)
            ->where('tenant_id', $order->tenant_id)
            ->get()
            ->keyBy('id');

        // No explicit lines means "the whole order".
        if ($lines === []) {
            $lines = $orderItems->map(static fn (OrderItem $item): array => [
                'order_item_id' => (int) $item->id,
            ])->values()->all();
        }

        $lineResults = [];

        foreach ($lines as $line) {
            $orderItemId = (int) $line['order_item_id'];
            $orderItem = $orderItems->get($orderItemId);

            if (! $orderItem) {
                $lineResults[] = [
                    'order_item_id' => $orderItemId,
                    'eligible' => false,
                    'reason' => 'line_not_in_order',
                    'returnable_quantity' => 0,
                ];

                continue;
            }

            $delivered = collect($deliveries[$orderItemId] ?? [])->sortBy('delivered_at');
            $alreadyReturned = $this->returnRequestRepository->returnedQuantityForOrderItem($tenantId, $orderItemId);
            $available = 0;
            foreach ($delivered as $batch) {
                $claimed = min($alreadyReturned, $batch['quantity']);
                $alreadyReturned -= $claimed;
                if (now()->lessThanOrEqualTo($batch['delivered_at']->copy()->addDays($windowDays)->endOfDay())) {
                    $available += $batch['quantity'] - $claimed;
                }
            }
            $requested = isset($line['quantity']) ? (int) $line['quantity'] : $available;

            $reason = null;

            if ($orderItem->product && $orderItem->product->is_returnable === false) {
                $reason = 'product_not_returnable';
            } elseif ($delivered->isEmpty()) {
                $reason = 'line_not_delivered';
            } elseif (now()->greaterThan($delivered->max('delivered_at')->copy()->addDays($windowDays)->endOfDay())) {
                $reason = 'window_expired';
            } elseif ($available <= 0 || $requested > $available || $requested <= 0) {
                // REQ-053-009: a unit guard, not a money guard. Refund's
                // headroom check only binds once a refund exists, so it
                // cannot stop three concurrent return requests for the same
                // single unit.
                $reason = 'quantity_exceeds_available';
            }

            $lineResults[] = [
                'order_item_id' => $orderItemId,
                'eligible' => $reason === null,
                'reason' => $reason,
                'returnable_quantity' => $available,
            ];
        }

        $everyLineEligible = $lineResults !== [] && ! in_array(false, array_column($lineResults, 'eligible'), true);

        return [
            'eligible' => $reasons === [] && $everyLineEligible,
            'delivered_at' => $deliveredAt?->toIso8601String(),
            'window_days' => $windowDays,
            'expires_at' => $expiresAt?->toIso8601String(),
            'reasons' => $reasons,
            'lines' => $lineResults,
        ];
    }

    // ------------------------------------------------------------------
    // Preview (REQ-053-007)
    // ------------------------------------------------------------------

    public function preview(Order $order, array $lines, int $tenantId, ?ReturnRefundMethod $method = null): array
    {
        $eligibility = $this->checkEligibility($order, $lines, $tenantId);

        if (! $eligibility['eligible']) {
            // No money section for an ineligible request: showing a refund
            // figure next to a rejection invites the customer to argue with
            // a number they were never going to receive.
            return ['eligibility' => $eligibility, 'refund' => null, 'available_refund_methods' => []];
        }

        $available = $this->availableRefundMethods($order, $method);
        $refundLines = $this->refundLinePayload($lines === [] ? $eligibility['lines'] : $lines, $eligibility);

        // The amount is Refund's own computation of these lines' remaining
        // refundable balance — the same routine initiate() uses internally,
        // so a preview and the refund that follows cannot disagree.
        $balances = $this->refunds->refundableBalanceForLines($order, $refundLines);

        return [
            'eligibility' => $eligibility,
            'available_refund_methods' => $available,
            'refund' => $this->refunds->preview($order, $refundLines, $balances['total_balance'], ($method ?? ReturnRefundMethod::ORIGINAL_PAYMENT)->refundMethodKey()),
        ];
    }

    // ------------------------------------------------------------------
    // Creation (REQ-053-002)
    // ------------------------------------------------------------------

    private function availableRefundMethods(Order $order, ?ReturnRefundMethod $requested): array
    {
        $available = [ReturnRefundMethod::ORIGINAL_PAYMENT->value];
        if (! $order->is_guest_checkout && app(WalletRefundInterface::class)
            ->canCreditCustomer((int) $order->tenant_id, (int) $order->user_id, (int) $order->currency_id)) {
            $available[] = ReturnRefundMethod::STORE_CREDIT->value;
        }
        if ($requested !== null && ! in_array($requested->value, $available, true)) {
            throw new ReturnIneligibleException(__('orderreturn::app.returns.feature-unavailable'));
        }

        return $available;
    }

    public function create(Order $order, array $lines, int $userId, int $tenantId, ?string $reason = null, ?string $notes = null, ?ReturnRefundMethod $preference = null): ReturnRequest
    {
        return DB::transaction(function () use ($order, $lines, $userId, $tenantId, $reason, $notes, $preference): ReturnRequest {
            $order = $this->orders->lockedForMutation($tenantId, (int) $order->id);
            if ((int) $order->user_id !== $userId) {
                throw new ModelNotFoundException;
            }

            $lines = $this->mergeDuplicateLines($lines);
            $eligibility = $this->checkEligibility($order, $lines, $tenantId);

            if (! $eligibility['eligible']) {
                throw new ReturnIneligibleException(__('orderreturn::app.errors.ineligible'), $eligibility);
            }

            $orderItems = OrderItem::where('order_id', $order->id)->where('tenant_id', $tenantId)->get()->keyBy('id');
            if ($lines === []) {
                $lines = $this->refundLinePayload($eligibility['lines'], $eligibility);
            }

            $this->availableRefundMethods($order, $preference);
            $return = $this->returnRequestRepository->create([
                'requested_refund_method' => $preference,
                'tenant_id' => $tenantId,
                'order_id' => (int) $order->id,
                'user_id' => $userId,
                'return_number' => $this->generateReturnNumber($tenantId),
                'status' => ReturnStatus::PENDING,
                'reason' => $reason,
                'notes' => $notes,
                'expires_at' => $this->intakeDeadline(),
            ]);

            $availableByLine = array_column($eligibility['lines'], 'returnable_quantity', 'order_item_id');

            foreach ($lines as $line) {
                $orderItemId = (int) $line['order_item_id'];
                $orderItem = $orderItems->get($orderItemId);
                $quantity = isset($line['quantity'])
                    ? (int) $line['quantity']
                    : (int) ($availableByLine[$orderItemId] ?? 0);

                $this->returnItemRepository->create([
                    'return_request_id' => (int) $return->id,
                    'order_item_id' => $orderItemId,
                    'variant_id' => $orderItem?->variant_id,
                    'quantity_requested' => $quantity,
                    'quantity_received' => 0,
                    'condition' => ReturnItemCondition::NEW,
                    'restock' => true,
                ]);
            }

            $this->writeHistory($return, null, ReturnStatus::PENDING, null, 'Return requested.');

            return $return->fresh(['items']);
        }, 3);
    }

    /**
     * Collapse repeated order_item_id entries, taking the widest quantity.
     *
     * The UNIQUE(return_request_id, order_item_id) index would reject the
     * second row anyway; merging first turns a 500 into the behaviour the
     * caller almost certainly meant.
     *
     * @param  list<array{order_item_id:int, quantity?:int}>  $lines
     * @return list<array{order_item_id:int, quantity?:int}>
     */
    private function mergeDuplicateLines(array $lines): array
    {
        $merged = [];

        foreach ($lines as $line) {
            $id = (int) $line['order_item_id'];

            if (! isset($merged[$id])) {
                $merged[$id] = ['order_item_id' => $id];

                if (isset($line['quantity'])) {
                    $merged[$id]['quantity'] = (int) $line['quantity'];
                }

                continue;
            }

            if (! isset($merged[$id]['quantity'])) {
                continue;
            }

            if (! isset($line['quantity'])) {
                unset($merged[$id]['quantity']);

                continue;
            }

            $merged[$id]['quantity'] = max($merged[$id]['quantity'], (int) $line['quantity']);
        }

        return array_values($merged);
    }

    /**
     * `{TENANT_CODE}-RTN-{YYYYMM}-{SEQ}`, unique per tenant by index.
     */
    private function generateReturnNumber(int $tenantId): string
    {
        $code = (string) (Tenant::where('id', $tenantId)->value('code') ?? $tenantId);
        $yearMonth = now()->format('Ym');
        $sequence = $this->returnRequestRepository->countForTenantMonth($tenantId, $yearMonth);

        // A count-derived sequence can collide when two returns are created
        // in the same instant; walk forward until the (tenant, number) pair
        // is actually free rather than letting the unique index 500.
        do {
            $sequence++;
            $candidate = sprintf('%s-RTN-%s-%04d', $code, $yearMonth, $sequence);
            $taken = ReturnRequest::where('tenant_id', $tenantId)
                ->where('return_number', $candidate)
                ->exists();
        } while ($taken);

        return $candidate;
    }

    // ------------------------------------------------------------------
    // State machine (REQ-053-002)
    // ------------------------------------------------------------------

    public function transition(ReturnRequest $return, ReturnStatus $to, ?object $actor = null, ?string $comment = null): ReturnRequest
    {
        return DB::transaction(fn () => $this->applyTransition(
            $this->lockReturn($return),
            $to,
            $actor,
            $comment,
        ), 3);
    }

    private function lockReturn(ReturnRequest $return): ReturnRequest
    {
        $this->orders->lockedForMutation((int) $return->tenant_id, (int) $return->order_id);

        return ReturnRequest::where('tenant_id', $return->tenant_id)
            ->where('order_id', $return->order_id)->whereKey($return->id)->lockForUpdate()->firstOrFail();
    }

    private function assertTransition(ReturnRequest $return, ReturnStatus $to): void
    {
        if (! $return->status->canTransitionTo($to)) {
            throw new InvalidReturnStatusTransitionException($return->status, $to);
        }
    }

    private function applyTransition(ReturnRequest $locked, ReturnStatus $to, ?object $actor, ?string $comment): ReturnRequest
    {
        $from = $locked->status;
        $this->assertTransition($locked, $to);
        $this->writeHistory($locked, $from, $to, $actor, $comment);

        $updated = $this->returnRequestRepository->update(
            array_merge(['status' => $to], $this->timestampsFor($to, $actor)),
            (int) $locked->id,
        );
        app(WebhookPublicationInterface::class)->publishAfterCommit(new ReturnStatusChanged($updated, $from, $to));

        return $updated;
    }

    /**
     * The audit columns that accompany each status, kept beside the
     * transition table so a new status cannot forget its stamp.
     *
     * @return array<string, mixed>
     */
    private function timestampsFor(ReturnStatus $to, ?object $actor): array
    {
        return match ($to) {
            ReturnStatus::APPROVED => [
                'approved_at' => now(),
                'approved_by_id' => $actor?->getKey(),
                'approved_by_type' => $actor?->getMorphClass(),
                'expires_at' => $this->intakeDeadline(),
            ],
            ReturnStatus::REJECTED => ['rejected_at' => now()],
            ReturnStatus::RECEIVED => ['received_at' => now()],
            ReturnStatus::RESTOCKED => ['restocked_at' => now()],
            ReturnStatus::REFUNDED => ['refunded_at' => now()],
            ReturnStatus::CANCELLED => ['cancelled_at' => now()],
            ReturnStatus::EXPIRED => ['expired_at' => now()],
            default => [],
        };
    }

    private function writeHistory(ReturnRequest $return, ?ReturnStatus $from, ReturnStatus $to, ?object $actor, ?string $comment = null): void
    {
        ReturnStatusHistory::create([
            'return_request_id' => (int) $return->id,
            'tenant_id' => (int) $return->tenant_id,
            'from_status' => $from,
            'to_status' => $to,
            'comment' => $comment,
            'changed_by_type' => $actor?->getMorphClass(),
            'changed_by_id' => $actor?->getKey(),
            'created_at' => now(),
        ]);
    }

    public function approve(ReturnRequest $return, object $actor, ?string $comment = null): ReturnRequest
    {
        return $this->transition($return, ReturnStatus::APPROVED, $actor, $comment ?? 'Return approved.');
    }

    public function reject(ReturnRequest $return, object $actor, string $reason): ReturnRequest
    {
        return DB::transaction(function () use ($return, $actor, $reason): ReturnRequest {
            $rejected = $this->applyTransition($this->lockReturn($return), ReturnStatus::REJECTED, $actor, $reason);

            return $this->returnRequestRepository->update(['rejection_reason' => $reason], (int) $rejected->id);
        }, 3);
    }

    private function intakeDeadline(): ?Carbon
    {
        $days = (int) config('orderreturn.intake_expiration_days');

        return $days > 0 ? now()->addDays($days) : null;
    }

    public function canCancelBeforeReceipt(ReturnRequest $return): bool
    {
        $port = ReturnPickupWorkReadInterface::class;

        return $return->status->canTransitionTo(ReturnStatus::CANCELLED)
            && $return->refund_progress === null
            && $return->refund_method === null
            && $return->exchange_order_id === null
            && ! $return->refunds()->exists()
            && ! $return->shipments()->exists()
            && ! $return->receipts()->exists()
            && ! $return->items()->where('quantity_received', '>', 0)->exists()
            && (! app()->bound($port) || ! app($port)->hasUnresolvedPickup((int) $return->tenant_id, (int) $return->id));
    }

    public function cancel(ReturnRequest $return, object $actor, string $reason): ReturnRequest
    {
        return DB::transaction(function () use ($return, $actor, $reason): ReturnRequest {
            $locked = $this->lockReturn($return);
            if ($locked->status === ReturnStatus::CANCELLED) {
                return $locked;
            }
            abort_unless($this->canCancelBeforeReceipt($locked), 409, __('orderreturn::app.errors.cancel-blocked'));

            return $this->applyTransition($locked, ReturnStatus::CANCELLED, $actor, $reason);
        }, 3);
    }

    public function expire(ReturnRequest $return): void
    {
        DB::transaction(function () use ($return): void {
            $locked = $this->lockReturn($return);
            if ($locked->expires_at?->isPast() && $this->canCancelBeforeReceipt($locked)) {
                $this->applyTransition($locked, ReturnStatus::EXPIRED, null, __('orderreturn::app.returns.expired'));
            }
        }, 3);
    }

    public function markReceived(ReturnRequest $return, array $inspectedLines, object $actor, ?int $shipmentId = null, ?string $requestId = null, bool $finalize = true): ReturnRequest
    {
        $lines = $this->receiptLines($inspectedLines);
        if (! $finalize && ($requestId === null || ($lines === [] && $shipmentId === null))) {
            throw ValidationException::withMessages(['items' => __('orderreturn::app.errors.partial-receipt-required')]);
        }
        $fingerprint = hash('sha256', json_encode([$shipmentId, $finalize, $lines], JSON_THROW_ON_ERROR));

        return DB::transaction(function () use ($return, $lines, $actor, $shipmentId, $requestId, $finalize, $fingerprint): ReturnRequest {
            $locked = $this->lockReturn($return);
            if ($requestId !== null) {
                $existing = $locked->receipts()->where('tenant_id', $locked->tenant_id)->where('request_id', $requestId)->first();
                if ($existing !== null) {
                    abort_unless(hash_equals($existing->fingerprint, $fingerprint), 409, __('orderreturn::app.errors.receipt-conflict'));

                    return $locked->load('items');
                }
            }

            $this->assertTransition($locked, ReturnStatus::RECEIVED);
            $this->assertPickupResolved($locked);
            $shipment = $this->resolveReceiptShipment($locked, $shipmentId, $finalize);
            if ($shipment === null && array_sum(array_column($lines, 'quantity_received')) > 0 && $locked->shipments()->exists()) {
                throw ValidationException::withMessages(['shipment_id' => __('orderreturn::app.errors.receipt-parcel-required')]);
            }
            $itemsById = $locked->items()->orderBy('id')->lockForUpdate()->get()->keyBy('id');
            $receivedTotal = $itemsById->sum('quantity_received');
            foreach ($lines as $id => $line) {
                $item = $itemsById->get($id);
                if ($item === null || $item->quantity_received + $line['quantity_received'] > $item->quantity_requested) {
                    throw ValidationException::withMessages(['items' => __('orderreturn::app.errors.invalid-receipt-line')]);
                }
                $this->recordInspection($item, $line);
                $receivedTotal += $line['quantity_received'];
            }
            if ($finalize && $itemsById->contains(fn (ReturnItem $item) => ! isset($lines[$item->id]) && $item->quantity_received < $item->quantity_requested)) {
                throw ValidationException::withMessages(['items' => __('orderreturn::app.errors.receipt-line-missing')]);
            }
            $locked->receipts()->create([
                'tenant_id' => $locked->tenant_id,
                'return_shipment_id' => $shipment?->id,
                'request_id' => $requestId ?? (string) Str::uuid(),
                'fingerprint' => $fingerprint,
                'lines' => array_values($lines),
                'finalized' => $finalize,
                'recorded_by_id' => $actor->getKey(),
                'recorded_by_type' => $actor->getMorphClass(),
            ]);
            $shipment?->update(['received_at' => now()]);
            if ($finalize) {
                $status = $receivedTotal > 0 ? ReturnStatus::RECEIVED : ReturnStatus::CANCELLED;
                $message = $receivedTotal > 0 ? 'orderreturn::app.returns.received' : 'orderreturn::app.returns.closed-empty';
                $locked = $this->applyTransition($locked, $status, $actor, __($message));
            }

            return $locked->load('items');
        }, 3);
    }

    private function receiptLines(array $inspectedLines): array
    {
        $lines = [];
        foreach ($inspectedLines as $line) {
            $id = (int) $line['return_item_id'];
            $qty = (int) $line['quantity_received'];
            $condition = ReturnItemCondition::tryFrom((int) $line['condition']);
            if ($id < 1 || isset($lines[$id]) || $qty < 0 || $condition === null) {
                throw ValidationException::withMessages(['items' => __('orderreturn::app.errors.invalid-receipt-line')]);
            }
            $lines[$id] = [
                'return_item_id' => $id, 'quantity_received' => $qty, 'condition' => $condition->value,
                'restock' => (bool) ($line['restock'] ?? true),
            ];
        }
        ksort($lines);

        return $lines;
    }

    private function resolveReceiptShipment(ReturnRequest $return, ?int $shipmentId, bool $finalize): ?ReturnShipment
    {
        $pending = $return->shipments()->whereNull('received_at')->whereNull('missing_at')->orderBy('id')->lockForUpdate()->get();
        if ($shipmentId !== null) {
            $shipment = $return->shipments()->whereKey($shipmentId)->lockForUpdate()->firstOrFail();
            abort_if($shipment->received_at !== null || $shipment->missing_at !== null, 409, __('orderreturn::app.errors.receipt-conflict'));
        } else {
            $shipment = $finalize && $pending->count() === 1 ? $pending->first() : null;
        }
        if (($finalize && $pending->count() > 1) || ($shipment === null && $pending->isNotEmpty())) {
            throw ValidationException::withMessages(['shipment_id' => __('orderreturn::app.errors.receipt-parcel-required')]);
        }

        return $shipment;
    }

    public function closeMissingShipment(ReturnRequest $return, int $shipmentId, TenantAdmin $actor, string $reason): ReturnRequest
    {
        if ((int) $actor->tenant_id !== (int) $return->tenant_id) {
            throw new ModelNotFoundException;
        }

        return DB::transaction(function () use ($return, $shipmentId, $actor, $reason): ReturnRequest {
            $locked = $this->lockReturn($return);
            $shipment = $locked->shipments()->whereKey($shipmentId)->lockForUpdate()->firstOrFail();
            if ($shipment->missing_at !== null && $shipment->missing_reason === $reason) {
                return $locked;
            }
            abort_unless($locked->hasOpenIntake() && $shipment->received_at === null && $shipment->missing_at === null,
                409, __('orderreturn::app.errors.missing-parcel-conflict'));
            $this->assertPickupResolved($locked);

            $shipment->update([
                'missing_at' => now(),
                'missing_by_id' => $actor->getKey(),
                'missing_reason' => $reason,
            ]);

            return $locked;
        }, 3);
    }

    private function recordInspection(ReturnItem $item, array $line): void
    {
        $qty = $line['quantity_received'];
        $condition = ReturnItemCondition::from($line['condition']);
        $previous = $item->quantity_received === 0 ? $condition : $item->condition;
        $summary = $qty > 0 && $condition->value > $previous->value ? $condition : $previous;
        $restockQuantity = $item->restockQuantity() + ($line['restock'] && $condition->isRestockable() ? $qty : 0);
        $this->returnItemRepository->update([
            'quantity_received' => $item->quantity_received + $qty,
            'condition' => $summary,
            'restock' => $restockQuantity > 0,
            'quantity_to_restock' => $restockQuantity,
            'inspected_at' => now(),
        ], (int) $item->id);
    }

    // ------------------------------------------------------------------
    // Vendor inspection (REQ-053-003) — advisory only
    // ------------------------------------------------------------------

    public function recordVendorInspection(ReturnRequest $return, int $vendorId, int $tenantId, array $lines): ReturnRequest
    {
        return DB::transaction(function () use ($return, $vendorId, $tenantId, $lines): ReturnRequest {
            $locked = $this->lockReturn($return);
            if (! $this->returnRequestRepository->findForVendor($vendorId, $tenantId, (int) $locked->id)) {
                throw new ModelNotFoundException;
            }

            if (! in_array($locked->status, [ReturnStatus::PENDING, ReturnStatus::APPROVED], true)) {
                throw new InvalidReturnStatusTransitionException($locked->status, ReturnStatus::RECEIVED);
            }

            $ownLines = $this->returnItemRepository
                ->ownedByVendor((int) $locked->id, (int) $locked->order_id, $vendorId, $tenantId)
                ->keyBy('id');
            foreach ($lines as $line) {
                /** @var ReturnItem|null $item */
                $item = $ownLines->get((int) $line['return_item_id']);

                // Silently skipping a line the vendor does not own is the
                // same anti-enumeration posture as the 404 on the request
                // itself: no signal about a competitor's lines.
                if (! $item) {
                    continue;
                }

                $physicallyInspected = $item->quantity_to_restock !== null;
                $update = $physicallyInspected ? [] : ['inspected_at' => now()];

                if (! $physicallyInspected && isset($line['condition'])) {
                    $update['condition'] = ReturnItemCondition::from((int) $line['condition']);
                }

                if (! $physicallyInspected && array_key_exists('restock', $line)) {
                    $update['restock'] = (bool) $line['restock'];
                }

                if (isset($line['vendor_recommendation'])) {
                    $update['vendor_recommendation'] = VendorReturnRecommendation::from((int) $line['vendor_recommendation']);
                }

                if (array_key_exists('inspection_notes', $line)) {
                    $update['inspection_notes'] = $line['inspection_notes'];
                }

                $this->returnItemRepository->update($update, (int) $item->id);
            }

            return $this->returnRequestRepository->loadVendorItems($locked, $vendorId, $tenantId);
        }, 3);
    }

    // ------------------------------------------------------------------
    // Restocking (REQ-053-004)
    // ------------------------------------------------------------------

    public function restock(ReturnRequest $return, object $actor, array $locations = []): ReturnRequest
    {
        return DB::transaction(function () use ($return, $actor, $locations): ReturnRequest {
            $locked = $this->lockReturn($return);
            if (! $locked->hasFinalReceipt() && $locked->status !== ReturnStatus::CANCELLED) {
                throw new InvalidReturnStatusTransitionException($locked->status, ReturnStatus::RESTOCKED);
            }
            if ($locked->restocked_at || $locked->status === ReturnStatus::CANCELLED) {
                return $locked->load('items');
            }

            $order = $locked->order;
            $items = $locked->items()->orderBy('id')->lockForUpdate()->get()->filter->isRestockable()->keyBy('id');
            $selectedLocations = array_column($locations, 'location_id', 'return_item_id');
            if (count($selectedLocations) !== count($locations) || collect(array_keys($selectedLocations))->diff($items->keys())->isNotEmpty()) {
                throw ValidationException::withMessages(['locations' => __('orderreturn::app.errors.restock-location-unavailable')]);
            }

            foreach ($items as $item) {
                $location = $this->restockLocation($order, $item, isset($selectedLocations[$item->id]) ? (int) $selectedLocations[$item->id] : null);

                $this->inventory->restock(
                    (int) $item->variant_id,
                    $item->restockQuantity(),
                    $item,
                    (int) $locked->tenant_id,
                    $location,
                    'return_restocked',
                );
                $this->returnItemRepository->update([
                    'restocked_at' => now(), 'restock_location_id' => $location,
                ], (int) $item->id);
            }

            $message = __('orderreturn::app.returns.restocked');
            if ($locked->status === ReturnStatus::RECEIVED) {
                return $this->applyTransition($locked, ReturnStatus::RESTOCKED, $actor, $message)->load('items');
            }
            $this->writeHistory($locked, $locked->status, $locked->status, $actor, $message);

            return $this->returnRequestRepository->update(['restocked_at' => now()], (int) $locked->id)->load('items');
        }, 3);
    }

    private function restockLocation(Order $order, ReturnItem $item, ?int $selected): int
    {
        $explicit = $selected !== null;
        if ($selected === null) {
            $candidates = InventoryReservation::where('tenant_id', $order->tenant_id)
                ->where('referenceable_type', $order->getMorphClass())->where('referenceable_id', $order->id)
                ->where('variant_id', $item->variant_id)->where('status', InventoryReservationStatus::CONFIRMED)
                ->distinct()->pluck('location_id');
            if ($candidates->count() !== 1) {
                throw new ReturnIneligibleException(__('orderreturn::app.errors.restock-location-unavailable'));
            }
            $selected = (int) $candidates->first();
        }

        $location = InventoryLocation::where('tenant_id', $order->tenant_id)
            ->where('is_active', 1)->whereKey($selected)->lockForUpdate()->first();
        if ($location === null) {
            if ($explicit) {
                throw new ModelNotFoundException;
            }
            throw new ReturnIneligibleException(__('orderreturn::app.errors.restock-location-unavailable'));
        }

        return (int) $location->id;
    }

    // ------------------------------------------------------------------
    // Refund triggering (REQ-053-005, REQ-053-008)
    // ------------------------------------------------------------------

    public function issueRefund(ReturnRequest $return, ReturnRefundMethod $method, object $actor): ReturnRequest
    {
        if ($method === ReturnRefundMethod::EXCHANGE) {
            throw new ReturnIneligibleException(__('orderreturn::app.returns.feature-unavailable'));
        }

        $accepted = DB::transaction(function () use ($return, $method, $actor): ReturnRequest {
            $locked = $this->lockReturn($return);
            if ($locked->requested_refund_method !== null && $locked->requested_refund_method !== $method) {
                throw new ReturnIneligibleException(__('orderreturn::app.errors.refund-method-locked'));
            }
            if ($locked->refund_progress !== null) {
                if ($locked->refund_method !== $method) {
                    throw new ReturnIneligibleException(__('orderreturn::app.errors.refund-method-locked'));
                }

                if ($locked->refund_progress === ReturnRefundProgress::ATTENTION && ! $locked->refunds()->exists()) {
                    return $this->returnRequestRepository->update([
                        'refund_progress' => ReturnRefundProgress::PENDING,
                        'refund_attempts' => 0,
                        'refund_next_attempt_at' => now(),
                    ], (int) $locked->id);
                }

                return $locked;
            }

            $this->availableRefundMethods($locked->order, $method);
            $this->assertTransition($locked, ReturnStatus::REFUNDED);
            if (! $locked->items()->where('quantity_received', '>', 0)->exists()) {
                throw new ReturnIneligibleException(__('orderreturn::app.errors.nothing-to-refund'));
            }
            if ($locked->refunds()->exists() && $locked->refund_method !== $method) {
                throw new ReturnIneligibleException(__('orderreturn::app.errors.refund-method-locked'));
            }

            return $this->returnRequestRepository->update([
                'refund_method' => $method,
                'refund_progress' => ReturnRefundProgress::PENDING,
                'refund_requested_by_type' => $actor->getMorphClass(),
                'refund_requested_by_id' => $actor->getKey(),
                'refund_next_attempt_at' => now(),
            ], (int) $locked->id);
        }, 3);

        return $this->reconcileRefund((int) $accepted->tenant_id, (int) $accepted->id)->load('items');
    }

    public function blocksStandaloneRefund(int $tenantId, int $orderId, array $lineIds): bool
    {
        return $this->returnRequestRepository->hasOpenReturnForLines($tenantId, $orderId, $lineIds);
    }

    public function reconcileStandaloneRefund(ReturnRequest $return, int $refundId, TenantAdmin $actor, string $reason): ReturnRequest
    {
        return DB::transaction(function () use ($return, $refundId, $actor, $reason): ReturnRequest {
            $locked = $this->lockReturn($return);
            if ($locked->reconciled_refund_id !== null && (int) $locked->reconciled_refund_id === $refundId
                && $locked->status === ReturnStatus::REFUNDED) {
                return $locked;
            }
            if (! $locked->status->canTransitionTo(ReturnStatus::REFUNDED)
                || ($locked->refund_progress !== null && $locked->refund_progress !== ReturnRefundProgress::ATTENTION)
                || $locked->refund_next_attempt_at !== null || $locked->refunds()->exists()) {
                throw new ReturnIneligibleException(__('orderreturn::operations.refund-credit-blocked'));
            }

            $lines = $locked->items()->where('quantity_received', '>', 0)->orderBy('id')->get()
                ->map(fn (ReturnItem $item): array => ['order_item_id' => (int) $item->order_item_id, 'quantity' => (int) $item->quantity_received])
                ->all();
            $credit = $this->refunds->verifyStandaloneReturnCredit($locked->order, $refundId, $lines);
            $method = $credit['destination']->isWallet() ? ReturnRefundMethod::STORE_CREDIT : ReturnRefundMethod::ORIGINAL_PAYMENT;
            if (($locked->requested_refund_method !== null && $locked->requested_refund_method !== $method)
                || ($locked->refund_method !== null && $locked->refund_method !== $method)
                || $this->returnRequestRepository->reconciledRefundExists((int) $locked->tenant_id, (int) $locked->order_id, $credit['command_id'])) {
                throw new ReturnIneligibleException(__('orderreturn::operations.refund-credit-mismatch'));
            }

            $locked->update([
                'reconciled_refund_command_id' => $credit['command_id'],
                'reconciled_refund_id' => $refundId,
                'refund_method' => $method,
                'refund_progress' => ReturnRefundProgress::SETTLED,
                'refund_requested_by_type' => $actor->getMorphClass(),
                'refund_requested_by_id' => $actor->getKey(),
            ]);

            return $this->applyTransition($locked, ReturnStatus::REFUNDED, $actor,
                __('orderreturn::operations.refund-credit-linked', ['id' => $refundId, 'reason' => $reason]));
        }, 3);
    }

    public function reconcileRefund(int $tenantId, int $returnId): ReturnRequest
    {
        $return = ReturnRequest::where('tenant_id', $tenantId)->findOrFail($returnId);
        $leased = DB::transaction(function () use ($return): ?ReturnRequest {
            $locked = $this->lockReturn($return);
            if ($locked->refund_next_attempt_at?->isFuture()
                || ($locked->refund_next_attempt_at === null
                    && ($locked->refund_progress !== null || ! $locked->refunds()->exists()))) {
                return null;
            }

            return $this->returnRequestRepository->update(
                ['refund_next_attempt_at' => now()->addMinutes(5)],
                (int) $locked->id,
            );
        }, 3);

        if (! $leased) {
            return $return->refresh();
        }

        try {
            $loyaltyOnly = $this->initiateRefundIfNeeded($leased);
        } catch (Throwable $e) {
            Log::warning('Return refund initiation deferred.', [
                'tenant_id' => $tenantId,
                'return_request_id' => $return->id,
                'error_class' => $e::class,
            ]);

            return DB::transaction(function () use ($return): ReturnRequest {
                $locked = $this->lockReturn($return);
                $attempts = $locked->refund_attempts + 1;

                return $this->returnRequestRepository->update([
                    'refund_attempts' => $attempts,
                    'refund_progress' => $attempts >= 5 ? ReturnRefundProgress::ATTENTION : ReturnRefundProgress::PENDING,
                    'refund_next_attempt_at' => $attempts >= 5 ? null : now()->addMinutes(5),
                ], (int) $locked->id);
            }, 3);
        }

        return DB::transaction(function () use ($return, $loyaltyOnly): ReturnRequest {
            $locked = $this->lockReturn($return);
            $statuses = $locked->refunds()->where('refunds.tenant_id', $locked->tenant_id)
                ->where('refunds.order_id', $locked->order_id)->effectiveLegs()->get(['refunds.status'])->pluck('status');
            $settled = $loyaltyOnly || ($statuses->isNotEmpty() && $statuses->every(fn ($status) => $status === RefundStatus::SUCCEEDED));
            $progress = match (true) {
                $settled => ReturnRefundProgress::SETTLED,
                $statuses->containsStrict(RefundStatus::FAILED) => ReturnRefundProgress::ATTENTION,
                $statuses->containsStrict(RefundStatus::SUCCEEDED) => ReturnRefundProgress::PARTIAL,
                default => ReturnRefundProgress::PENDING,
            };
            $awaitingSettlement = ! $settled && ($statuses->isEmpty() || $statuses->containsStrict(RefundStatus::PENDING)
                || $statuses->containsStrict(RefundStatus::MANUAL_PENDING));
            $updated = $this->returnRequestRepository->update([
                'refund_progress' => $progress,
                'refund_attempts' => 0,
                'refund_next_attempt_at' => $awaitingSettlement ? now()->addMinutes(5) : null,
            ], (int) $locked->id);
            if ($settled && $updated->status->canTransitionTo(ReturnStatus::REFUNDED)) {
                $loyaltyLines = $this->loyaltyOnlyReturnLines($updated);
                if ($loyaltyLines !== []) {
                    app(LoyaltyRefundInterface::class)->applySuccessfulRefund(new SuccessfulRefundData(
                        (int) $updated->tenant_id, (int) $updated->order_id, null, (int) $updated->order->currency_id,
                        $loyaltyLines, '0.00', 'return-loyalty:'.$updated->id, restoreOnly: true,
                    ));
                }

                return $this->applyTransition($updated, ReturnStatus::REFUNDED, $updated->refundRequestedBy, 'Refund settled.');
            }

            return $updated;
        }, 3);
    }

    public function canRecoverRefund(int $tenantId, int $orderId, int $returnId): bool
    {
        return $this->recoverableRefundSource($tenantId, $orderId, $returnId)
            ->where('refund_method', ReturnRefundMethod::ORIGINAL_PAYMENT->value)->exists();
    }

    public function requestRefundRecheck(int $tenantId, int $orderId, int $returnId): void
    {
        $this->recoverableRefundSource($tenantId, $orderId, $returnId)->update(['refund_next_attempt_at' => now()]);
    }

    private function recoverableRefundSource(int $tenantId, int $orderId, int $returnId): Builder
    {
        return ReturnRequest::query()->where('tenant_id', $tenantId)->where('order_id', $orderId)
            ->whereKey($returnId)->whereNotNull('refund_method')->whereIn('status', [
                ReturnStatus::RECEIVED->value,
                ReturnStatus::RESTOCKED->value,
            ]);
    }

    private function initiateRefundIfNeeded(ReturnRequest $return): bool
    {
        if ($return->refunds()->where('refunds.tenant_id', $return->tenant_id)
            ->where('refunds.order_id', $return->order_id)->exists()) {
            return false;
        }
        $order = $return->order;
        if (! $order) {
            throw new ReturnIneligibleException(__('orderreturn::app.errors.order-missing'));
        }

        $lines = $return->items()->where('quantity_received', '>', 0)->orderBy('id')->get()
            ->map(fn (ReturnItem $item) => [
                'order_item_id' => (int) $item->order_item_id,
                'quantity' => (int) $item->quantity_received,
            ])->all();
        $loyaltyLines = $this->loyaltyOnlyReturnLines($return);
        if ($loyaltyLines !== []) {
            $loyaltyIds = array_column($loyaltyLines, 'orderItemId');
            $lines = array_values(array_filter($lines, fn ($line) => ! in_array($line['order_item_id'], $loyaltyIds, true)));
            if ($lines === []) {
                return true;
            }
        }
        $balances = $this->refunds->refundableBalanceForLines($order, $lines);
        $this->refunds->initiate($order, $lines, $balances['total_balance'], $return->refundRequestedBy,
            $return->refund_method->refundMethodKey(), $return->reason, "return-{$return->id}", 'return', (int) $return->id);

        return false;
    }

    /** @return list<RefundItemData> */
    private function loyaltyOnlyReturnLines(ReturnRequest $return): array
    {
        $order = $return->order;
        if (! $order || ! app()->bound(LoyaltyRefundInterface::class)
            || bccomp((string) ($order->loyalty_discount_total ?? '0.00'), '0.00', 2) <= 0) {
            return [];
        }
        $basis = app(PaidOrderItemBasisInterface::class)->forOrder((int) $return->tenant_id, (int) $order->id);
        if (! $basis->hasExactPaidAmounts()) {
            return [];
        }
        $fullyFunded = collect($basis->items)->filter(fn ($line) => bccomp($line->paidGross, '0.00', 2) === 0
            && bccomp($line->loyaltyDiscount, '0.00', 2) > 0)->keyBy('orderItemId');

        return $return->items()->where('quantity_received', '>', 0)->orderBy('id')->get()
            ->filter(fn (ReturnItem $item) => $fullyFunded->has((int) $item->order_item_id))
            ->map(fn (ReturnItem $item) => new RefundItemData(null, (int) $item->order_item_id,
                (int) $item->quantity_received, $fullyFunded->get((int) $item->order_item_id)->quantity, '0.00'))
            ->values()->all();
    }

    public function exchange(ReturnRequest $return, TenantAdmin $actor, string $reason): ReturnRequest
    {
        try {
            return DB::transaction(function () use ($return, $actor, $reason): ReturnRequest {
                $locked = $this->lockReturn($return);
                if ((int) $actor->tenant_id !== (int) $locked->tenant_id) {
                    throw new ModelNotFoundException;
                }
                if ($locked->status === ReturnStatus::EXCHANGED && $locked->load('exchangeOrder')->retainedReplacement()) {
                    return $locked;
                }
                if (! $locked->hasExchangeEligibility() || $locked->refunds()->exists()
                    || $this->returnRequestRepository->orderHasUnsettledRefund($locked)) {
                    throw new ReplacementUnavailable;
                }
                $quantities = $locked->items()->where('quantity_received', '>', 0)
                    ->orderBy('id')->lockForUpdate()->pluck('quantity_received', 'order_item_id')
                    ->map(fn ($quantity): int => (int) $quantity)->all();
                if ($quantities === []) {
                    throw new ReplacementUnavailable;
                }

                $replacement = app(OrderReplacementInterface::class)->place((int) $locked->tenant_id,
                    (int) $locked->order_id, (int) $locked->id, $quantities, $actor);
                $updated = $this->returnRequestRepository->update([
                    'refund_method' => ReturnRefundMethod::EXCHANGE,
                    'exchange_order_id' => $replacement->id,
                ], (int) $locked->id);

                return $this->applyTransition($updated, ReturnStatus::EXCHANGED, $actor, $reason)->load('exchangeOrder');
            }, 3);
        } catch (ReplacementUnavailable|InsufficientStockException) {
            throw new ReturnIneligibleException(__('orderreturn::app.errors.exchange-unavailable'));
        }
    }

    /**
     * Requested lines reduced to what Refund needs, dropping any line the
     * eligibility pass rejected.
     *
     * @param  list<array{order_item_id:int, quantity?:int}>  $lines
     * @param  array<string, mixed>  $eligibility
     * @return list<array{order_item_id:int, quantity:int}>
     */
    private function refundLinePayload(array $lines, array $eligibility): array
    {
        $availableByLine = array_column($eligibility['lines'], 'returnable_quantity', 'order_item_id');
        $payload = [];

        foreach ($this->mergeDuplicateLines($lines) as $line) {
            $id = (int) $line['order_item_id'];
            $quantity = isset($line['quantity'])
                ? (int) $line['quantity']
                : (int) ($availableByLine[$id] ?? 0);

            if ($quantity > 0) {
                $payload[] = ['order_item_id' => $id, 'quantity' => $quantity];
            }
        }

        return $payload;
    }

    // ------------------------------------------------------------------
    // Reverse logistics (REQ-053-012)
    // ------------------------------------------------------------------

    public function attachShipment(ReturnRequest $return, array $data): ReturnShipment
    {
        $key = isset($data['idempotency_key']) ? strtolower($data['idempotency_key']) : null;
        $fields = [
            'carrier' => $data['carrier'] ?? null,
            'tracking_number' => $data['tracking_number'] ?? null,
            'tracking_url' => $data['tracking_url'] ?? null,
            'shipped_at' => $data['shipped_at'] ?? null,
        ];
        $fingerprint = $key === null ? null : hash('sha256', json_encode($fields, JSON_THROW_ON_ERROR));

        return DB::transaction(function () use ($return, $fields, $key, $fingerprint): ReturnShipment {
            $locked = $this->lockReturn($return);
            if ($key !== null) {
                $existing = $locked->shipments()->where('attachment_key', $key)->first();
                if ($existing) {
                    abort_unless($existing->attachment_fingerprint === $fingerprint, 409, __('orderreturn::operations.attachment-conflict'));

                    return $existing;
                }
            }

            if ($locked->status !== ReturnStatus::APPROVED) {
                throw new InvalidReturnStatusTransitionException(
                    $locked->status,
                    ReturnStatus::RECEIVED,
                    __('orderreturn::app.errors.shipment-not-allowed'),
                );
            }
            $this->assertPickupResolved($locked);

            if (isset($fields['carrier'], $fields['tracking_number'])) {
                $tracked = $locked->shipments()->where('carrier', $fields['carrier'])
                    ->where('tracking_number', $fields['tracking_number'])->orderBy('id')->first();
                if ($tracked !== null) {
                    abort_unless($key === null && $tracked->tracking_url === $fields['tracking_url']
                        && ($fields['shipped_at'] === null || $tracked->shipped_at?->equalTo(Carbon::parse($fields['shipped_at']))),
                        409, __('orderreturn::operations.tracking-conflict'));

                    return $tracked;
                }
            }

            return $locked->shipments()->create([
                ...$fields,
                'shipped_at' => $fields['shipped_at'] ?? now(),
                'attachment_key' => $key,
                'attachment_fingerprint' => $fingerprint,
            ]);
        }, 3);
    }

    private function assertPickupResolved(ReturnRequest $return): void
    {
        $port = ReturnPickupWorkReadInterface::class;
        if (app()->bound($port) && app($port)->hasUnresolvedPickup((int) $return->tenant_id, (int) $return->id)) {
            throw new ReturnIneligibleException(__('orderreturn::app.errors.pickup-unresolved'));
        }
    }

    // ------------------------------------------------------------------
    // Surface-scoped reads
    // ------------------------------------------------------------------

    public function listForTenant(int $tenantId, array $filters = [], int $perPage = 15): LengthAwarePaginator
    {
        return $this->returnRequestRepository->list($tenantId, $filters, $perPage);
    }

    public function updateNotes(ReturnRequest $return, ?string $notes): ReturnRequest
    {
        return $this->returnRequestRepository->update(['notes' => $notes], (int) $return->id);
    }

    public function findForTenant(int $tenantId, int $returnId): ?ReturnRequest
    {
        return $this->returnRequestRepository->findById($returnId, $tenantId);
    }

    public function listForUser(int $userId, int $tenantId, array $filters = [], int $perPage = 15): LengthAwarePaginator
    {
        return $this->returnRequestRepository->listForUser($userId, $tenantId, $filters, $perPage);
    }

    public function findForUser(int $userId, int $tenantId, int $returnId): ?ReturnRequest
    {
        return $this->returnRequestRepository->findForUser($userId, $tenantId, $returnId);
    }

    public function listForVendor(int $vendorId, int $tenantId, array $filters = [], int $perPage = 15): LengthAwarePaginator
    {
        return $this->returnRequestRepository->listForVendor($vendorId, $tenantId, $filters, $perPage);
    }

    public function findForVendor(int $vendorId, int $tenantId, int $returnId): ?ReturnRequest
    {
        $return = $this->returnRequestRepository->findForVendor($vendorId, $tenantId, $returnId);

        return $return === null
            ? null
            : $this->returnRequestRepository->loadVendorItems($return, $vendorId, $tenantId);
    }

    public function listGlobal(array $filters = [], int $perPage = 15): LengthAwarePaginator
    {
        return $this->returnRequestRepository->listGlobal($filters, $perPage);
    }

    public function findGlobal(int $returnId): ?ReturnRequest
    {
        return $this->returnRequestRepository->findGlobal($returnId);
    }
}
