<?php

declare(strict_types=1);

namespace Modules\OrderReturn\App\Services;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Modules\Inventory\App\Contracts\InventoryServiceInterface;
use Modules\Order\App\Enums\PaymentStatus as OrderPaymentStatus;
use Modules\Order\App\Models\Order;
use Modules\Order\App\Models\OrderItem;
use Modules\OrderReturn\App\Contracts\ReturnPolicyServiceInterface;
use Modules\OrderReturn\App\Contracts\ReturnServiceInterface;
use Modules\OrderReturn\App\Enums\ReturnItemCondition;
use Modules\OrderReturn\App\Enums\ReturnRefundMethod;
use Modules\OrderReturn\App\Enums\ReturnStatus;
use Modules\OrderReturn\App\Enums\VendorReturnRecommendation;
use Modules\OrderReturn\App\Events\ReturnStatusChanged;
use Modules\OrderReturn\App\Exceptions\InvalidReturnStatusTransitionException;
use Modules\OrderReturn\App\Exceptions\ReturnIneligibleException;
use Modules\OrderReturn\App\Models\ReturnItem;
use Modules\OrderReturn\App\Models\ReturnRequest;
use Modules\OrderReturn\App\Models\ReturnShipment;
use Modules\OrderReturn\App\Models\ReturnStatusHistory;
use Modules\OrderReturn\App\Repositories\ReturnItemRepository;
use Modules\OrderReturn\App\Repositories\ReturnRequestRepository;
use Modules\Refund\App\Contracts\RefundServiceInterface;
use Modules\Refund\App\Enums\RefundStatus;
use Modules\Tenant\App\Models\Tenant;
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
    public function __construct(
        protected readonly ReturnRequestRepository $returnRequestRepository,
        protected readonly ReturnItemRepository $returnItemRepository,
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
        $windowDays = $this->policy->getReturnWindowDays($tenantId);
        $deliveredAt = $this->policy->resolveDeliveredAt($order);
        $expiresAt = $this->policy->returnWindowExpiresAt($order, $tenantId);

        $reasons = [];

        if ((int) $order->tenant_id !== $tenantId) {
            $reasons[] = 'order_not_in_tenant';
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

            $alreadyReturned = $this->returnRequestRepository->returnedQuantityForOrderItem($tenantId, $orderItemId);
            $available = max(0, (int) $orderItem->quantity - $alreadyReturned);
            $requested = isset($line['quantity']) ? (int) $line['quantity'] : $available;

            $reason = null;

            if ($orderItem->product && $orderItem->product->is_returnable === false) {
                $reason = 'product_not_returnable';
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

    public function preview(Order $order, array $lines, int $tenantId): array
    {
        $eligibility = $this->checkEligibility($order, $lines, $tenantId);

        if (! $eligibility['eligible']) {
            // No money section for an ineligible request: showing a refund
            // figure next to a rejection invites the customer to argue with
            // a number they were never going to receive.
            return ['eligibility' => $eligibility, 'refund' => null];
        }

        $refundLines = $this->refundLinePayload($lines, $eligibility);

        // The amount is Refund's own computation of these lines' remaining
        // refundable balance — the same routine initiate() uses internally,
        // so a preview and the refund that follows cannot disagree.
        $balances = $this->refunds->refundableBalanceForLines($order, $refundLines);

        return [
            'eligibility' => $eligibility,
            'refund' => $this->refunds->preview($order, $refundLines, $balances['total_balance']),
        ];
    }

    // ------------------------------------------------------------------
    // Creation (REQ-053-002)
    // ------------------------------------------------------------------

    public function create(Order $order, array $lines, int $userId, int $tenantId, ?string $reason = null, ?string $notes = null): ReturnRequest
    {
        $eligibility = $this->checkEligibility($order, $lines, $tenantId);

        if (! $eligibility['eligible']) {
            throw new ReturnIneligibleException(
                __('orderreturn::app.errors.ineligible'),
                $eligibility,
            );
        }

        $orderItems = OrderItem::where('order_id', $order->id)
            ->where('tenant_id', $tenantId)
            ->get()
            ->keyBy('id');

        return DB::transaction(function () use ($order, $lines, $userId, $tenantId, $reason, $notes, $eligibility, $orderItems): ReturnRequest {
            $return = $this->returnRequestRepository->create([
                'tenant_id' => $tenantId,
                'order_id' => (int) $order->id,
                'user_id' => $userId,
                'return_number' => $this->generateReturnNumber($tenantId),
                'status' => ReturnStatus::PENDING,
                'reason' => $reason,
                'notes' => $notes,
            ]);

            $availableByLine = array_column($eligibility['lines'], 'returnable_quantity', 'order_item_id');

            foreach ($this->mergeDuplicateLines($lines) as $line) {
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
        });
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
        return DB::transaction(function () use ($return, $to, $actor, $comment): ReturnRequest {
            /** @var ReturnRequest|null $locked */
            $locked = ReturnRequest::where('id', $return->id)->lockForUpdate()->first();

            if (! $locked) {
                throw new InvalidReturnStatusTransitionException(null, $to);
            }

            $from = $locked->status;

            // Re-read inside the lock: two concurrent approvals block here,
            // and the second sees the status the first committed.
            if (! $from->canTransitionTo($to)) {
                throw new InvalidReturnStatusTransitionException($from, $to);
            }

            $this->writeHistory($locked, $from, $to, $actor, $comment);

            $this->returnRequestRepository->update(
                array_merge(['status' => $to], $this->timestampsFor($to, $actor)),
                (int) $locked->id,
            );

            $updated = $locked->fresh();
            DB::afterCommit(fn () => ReturnStatusChanged::dispatch($updated, $from, $to));

            return $updated;
        });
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
            ],
            ReturnStatus::REJECTED => ['rejected_at' => now()],
            ReturnStatus::RECEIVED => ['received_at' => now()],
            ReturnStatus::RESTOCKED => ['restocked_at' => now()],
            ReturnStatus::REFUNDED => ['refunded_at' => now()],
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
        $rejected = $this->transition($return, ReturnStatus::REJECTED, $actor, $reason);

        // Recorded separately from the customer's own `reason` so the two
        // narratives never overwrite each other.
        return $this->returnRequestRepository->update(['rejection_reason' => $reason], (int) $rejected->id);
    }

    public function markReceived(ReturnRequest $return, array $inspectedLines, object $actor): ReturnRequest
    {
        $itemsById = $return->items()->get()->keyBy('id');

        DB::transaction(function () use ($inspectedLines, $itemsById): void {
            foreach ($inspectedLines as $line) {
                /** @var ReturnItem|null $item */
                $item = $itemsById->get((int) $line['return_item_id']);

                if (! $item) {
                    continue;
                }

                // Received can never exceed what was requested — an inspector
                // typo must not create refundable units out of nothing.
                $received = min((int) $line['quantity_received'], (int) $item->quantity_requested);

                $this->returnItemRepository->update([
                    'quantity_received' => max(0, $received),
                    'condition' => ReturnItemCondition::from((int) $line['condition']),
                    'restock' => (bool) ($line['restock'] ?? true),
                    'inspected_at' => now(),
                ], (int) $item->id);
            }
        });

        $received = $this->transition($return, ReturnStatus::RECEIVED, $actor, 'Return received and inspected.');

        // Close out the reverse-logistics leg too, so the shipment and the
        // request agree on when the goods landed.
        $return->shipments()->whereNull('received_at')->update(['received_at' => now()]);

        return $received->fresh(['items']);
    }

    // ------------------------------------------------------------------
    // Vendor inspection (REQ-053-003) — advisory only
    // ------------------------------------------------------------------

    public function recordVendorInspection(ReturnRequest $return, int $vendorId, int $tenantId, array $lines): ReturnRequest
    {
        $ownLines = $this->returnItemRepository
            ->ownedByVendor((int) $return->id, $vendorId, $tenantId)
            ->keyBy('id');

        DB::transaction(function () use ($lines, $ownLines): void {
            foreach ($lines as $line) {
                /** @var ReturnItem|null $item */
                $item = $ownLines->get((int) $line['return_item_id']);

                // Silently skipping a line the vendor does not own is the
                // same anti-enumeration posture as the 404 on the request
                // itself: no signal about a competitor's lines.
                if (! $item) {
                    continue;
                }

                $update = ['inspected_at' => now()];

                if (isset($line['condition'])) {
                    $update['condition'] = ReturnItemCondition::from((int) $line['condition']);
                }

                if (array_key_exists('restock', $line)) {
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
        });

        // Deliberately no transition() call: a vendor's verdict is advice for
        // the tenant admin, never an authority over the request.
        return $return->fresh(['items']);
    }

    // ------------------------------------------------------------------
    // Restocking (REQ-053-004)
    // ------------------------------------------------------------------

    public function restock(ReturnRequest $return, object $actor): ReturnRequest
    {
        $tenantId = (int) $return->tenant_id;

        foreach ($return->items()->get() as $item) {
            /** @var ReturnItem $item */
            if (! $item->isRestockable()) {
                continue;
            }

            // Inventory owns the ledger: it increments on_hand and writes the
            // `return` movement. This module records only that the line has
            // been credited, which is what makes a repeat call a no-op.
            $this->inventory->restock(
                (int) $item->variant_id,
                (int) $item->quantity_received,
                $item,
                $tenantId,
                null,
                'return_restocked',
            );

            $this->returnItemRepository->update(['restocked_at' => now()], (int) $item->id);
        }

        // A second call after everything is already restocked would be an
        // invalid restocked→restocked transition; treat it as the no-op the
        // caller meant.
        if ($return->fresh()->status === ReturnStatus::RESTOCKED) {
            return $return->fresh(['items']);
        }

        return $this->transition($return, ReturnStatus::RESTOCKED, $actor, 'Qualifying items restocked.')
            ->fresh(['items']);
    }

    // ------------------------------------------------------------------
    // Refund triggering (REQ-053-005, REQ-053-008)
    // ------------------------------------------------------------------

    public function issueRefund(ReturnRequest $return, ReturnRefundMethod $method, object $actor): ReturnRequest
    {
        $order = $return->order;

        if (! $order) {
            throw new ReturnIneligibleException(__('orderreturn::app.errors.order-missing'));
        }

        $lines = [];

        foreach ($return->items()->get() as $item) {
            /** @var ReturnItem $item */
            // Inspected quantities only. A customer who asked to return 3 and
            // sent back 2 is refunded for 2.
            if ((int) $item->quantity_received <= 0) {
                continue;
            }

            $lines[] = [
                'order_item_id' => (int) $item->order_item_id,
                'quantity' => (int) $item->quantity_received,
            ];
        }

        if ($lines === []) {
            throw new ReturnIneligibleException(__('orderreturn::app.errors.nothing-to-refund'));
        }

        // The amount is Refund's number, computed by Refund, from these
        // lines. This module never adds, multiplies or rounds money.
        $balances = $this->refunds->refundableBalanceForLines($order, $lines);

        $this->returnRequestRepository->update(['refund_method' => $method], (int) $return->id);

        // Refund's initiate() closes its own transaction before dispatching
        // to the gateway (REQ-052-009); nothing here re-wraps it, so a
        // failure below can never roll back money that already moved.
        $refunds = $this->refunds->initiate(
            $order,
            $lines,
            $balances['total_balance'],
            $actor,
            $method->refundMethodKey(),
            $return->reason,
            // One ReturnRequest issues at most one refund allocation group —
            // a retried issueRefund() call replays the original legs instead
            // of duplicating them (BUG-004).
            "return-{$return->id}",
            'return',
            (int) $return->id,
        );

        try {
            // A manual-gateway leg is committed as owed but not yet settled;
            // the return stays where it is until a human settles it, and the
            // pending state is visible on the resource rather than silent.
            $pending = collect($refunds)->contains(
                static fn ($refund): bool => $refund->status === RefundStatus::MANUAL_PENDING
            );

            if ($pending) {
                return $return->fresh(['items']);
            }

            return $this->transition($return, ReturnStatus::REFUNDED, $actor, 'Refund issued.')
                ->fresh(['items']);
        } catch (Throwable $e) {
            // REQ-053-008: the refund exists and the money has moved (or is
            // committed as owed). Never reverse it, never un-restock — raise
            // a reconciliation incident a human can act on.
            Log::critical('Return refund dispatched but the return could not be finalised.', [
                'return_request_id' => $return->id,
                'refund_ids' => collect($refunds)->pluck('id')->all(),
                'error' => $e->getMessage(),
            ]);

            return $return->fresh(['items']);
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
        if ($return->status !== ReturnStatus::APPROVED) {
            throw new InvalidReturnStatusTransitionException(
                $return->status,
                ReturnStatus::RECEIVED,
                __('orderreturn::app.errors.shipment-not-allowed'),
            );
        }

        return ReturnShipment::create([
            'return_request_id' => (int) $return->id,
            'carrier' => $data['carrier'] ?? null,
            'tracking_number' => $data['tracking_number'] ?? null,
            'tracking_url' => $data['tracking_url'] ?? null,
            'shipped_at' => $data['shipped_at'] ?? now(),
        ]);
    }

    // ------------------------------------------------------------------
    // Surface-scoped reads
    // ------------------------------------------------------------------

    public function listForTenant(int $tenantId, array $filters = [], int $perPage = 15): LengthAwarePaginator
    {
        return $this->returnRequestRepository->list($tenantId, $filters, $perPage);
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
