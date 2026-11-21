<?php

declare(strict_types=1);

namespace Modules\Refund\App\Contracts;

use Modules\Order\App\Models\Order;
use Modules\Payment\App\Models\Payment;
use Modules\Refund\App\Enums\RefundDestination;
use Modules\Refund\App\Models\Refund;

interface RefundServiceInterface
{
    /**
     * Verify that one settled standalone command covers exactly the received lines.
     *
     * @return array{command_id:int, destination: RefundDestination}
     */
    public function verifyStandaloneReturnCredit(Order $order, int $refundId, array $lines): array;

    public function blocksWalletSettlement(int $tenantId, int $orderId): bool;

    public function settledTotalForOrder(Order $order): string;

    /** Allocate or replay the durable refund obligation for a pre-handoff cancellation. */
    public function refundForCancellation(Order $order): void;

    public function publishSettledEffects(Refund $refund): void;

    public function permitsSourceAbandonment(int $tenantId, int $orderId, string $sourceType, int $sourceId): bool;

    /**
     * payment.amount − every headroom-reserving refund (pending,
     * manual_pending, succeeded) on that payment, clamped at zero.
     *
     * On a 079-multi-vendor-checkout invoice payment this is the SHARED
     * ceiling across all sibling orders; the per-order ceiling is applied
     * internally by preview()/initiate().
     */
    public function availableHeadroom(Payment $payment): string;

    /**
     * Resolve each requested line to its remaining refundable balance.
     *
     * Promoted onto the interface for OrderReturn (053): a consumer that must
     * not compute money itself still needs the amount `initiate()` requires.
     * This is the exact routine preview() and initiate() use internally, so
     * asking for the figure here can never disagree with what they allocate.
     *
     * @param  list<array{order_item_id:int, quantity?:int}>  $lines
     * @return array{lines: list<array<string, mixed>>, total_balance: string}
     */
    public function refundableBalanceForLines(Order $order, array $lines, bool $lockForUpdate = false): array;

    /**
     * Preview allocation without writes or retained locks.
     *
     * @param  list<array{order_item_id:int, quantity?:int}>  $lines
     * @return array<string, mixed>
     */
    public function preview(Order $order, array $lines, string $amount, string $method = 'gateway'): array;

    /**
     * Allocate + create refunds inside a transaction, then process each leg
     * outside that transaction.
     *
     * $idempotencyKey (tenant-scoped) makes one logical refund decision
     * produce at most one allocation group — a replay with the same key
     * returns the original legs instead of allocating again (BUG-004).
     * $sourceType/$sourceId identify the decision that authorized this
     * refund (e.g. 'return' + OrderReturn ID) so downstream consumers stop
     * classifying refunds by parsing the free-text reason (DATA-001).
     *
     * @param  list<array{order_item_id:int, quantity?:int}>  $lines
     * @param  object|null  $actor  Morphable initiator
     * @return list<Refund>
     */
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
    ): array;

    public function process(Refund $refund): Refund;

    /**
     * BE-4: settle a manual_pending refund. The settlement reference is the
     * mandatory human evidence of the out-of-band transfer; the proof file
     * path (optional) is a private-disk object stored by the caller.
     */
    public function settle(Refund $refund, object $actor, ?string $comment = null, ?string $settlementReference = null, ?string $settlementProofPath = null): Refund;

    /**
     * Terminal failure path for a manual_pending refund (BUG-007): an
     * authorized actor withdraws an erroneous or no-longer-payable manual
     * refund, releasing its reserved headroom without falsely marking it
     * paid.
     */
    public function withdraw(Refund $refund, object $actor, ?string $reason = null): Refund;

    public function markSucceeded(Refund $refund, ?string $providerRefundId = null, ?object $actor = null): Refund;

    /**
     * BE-4: adopt a late provider success for a FAILED leg that has no
     * replacement leg — FAILED → SUCCEEDED with history, caches, and the
     * settled-effects outbox.
     */
    public function markSucceededFromFailed(Refund $refund, ?string $providerRefundId = null, ?object $actor = null): Refund;

    public function markFailed(Refund $refund, ?string $failureReason = null, ?object $actor = null): Refund;

    /**
     * BE-4: ask the provider whether a PENDING online refund leg executed.
     * Returns 'settled', 'verified_not_executed' or 'unknown'.
     */
    public function inquirePendingRefund(Refund $refund): string;

    /**
     * BE-4: tenant operator action — run a gateway refund inquiry for a
     * stuck PENDING online leg (eligible two minutes after dispatch) and
     * settle or verify it when the provider answer is definitive.
     */
    public function verifyRefundWithGateway(Refund $refund, ?object $actor = null): Refund;

    /**
     * BE-4: how many gateway inquiries for this refund already answered
     * unknown (drives the lost-webhook case threshold).
     */
    public function unknownInquiryAttempts(Refund $refund): int;

    /**
     * The single pending refund whose gateway reference matches within the tenant and payment.
     */
    public function findPendingByPayment(int $tenantId, int $paymentId, string $providerRefundId): ?Refund;

    /**
     * BE-4: the single FAILED refund without a replacement leg whose gateway
     * reference matches within the tenant and payment — the candidate for a
     * late provider success (null when ambiguous or replaced).
     */
    public function findLateSuccessCandidate(int $tenantId, int $paymentId, string $providerRefundId): ?Refund;

    public function validateAmount(Order $order, string $amount): void;

    /**
     * @param  array<string, mixed>  $filters
     */
    public function list(int $tenantId, array $filters = [], int $perPage = 15);

    public function findForTenant(int $tenantId, int $refundId): ?Refund;

    public function findForVendor(int $vendorId, int $tenantId, int $refundId): ?Refund;

    /**
     * @param  array<string, mixed>  $filters
     */
    public function listForVendor(int $vendorId, int $tenantId, array $filters = [], int $perPage = 15);

    public function findForUser(int $userId, int $tenantId, int $refundId): ?Refund;

    /**
     * @param  array<string, mixed>  $filters
     */
    public function listForUser(int $userId, int $tenantId, array $filters = [], int $perPage = 15);

    /**
     * Admin cross-tenant lookup (404 when missing).
     */
    public function findGlobal(int $refundId): ?Refund;

    /**
     * @param  array<string, mixed>  $filters
     */
    public function listGlobal(array $filters = [], int $perPage = 15);
}
