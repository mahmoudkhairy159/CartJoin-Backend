<?php

declare(strict_types=1);

namespace Modules\Refund\App\Contracts;

use Modules\Order\App\Models\Order;
use Modules\Refund\App\Models\Refund;

interface RefundServiceInterface
{
    /**
     * Preview allocation without writes or retained locks.
     *
     * @param  list<array{order_item_id:int, quantity?:int}>  $lines
     * @return array<string, mixed>
     */
    public function preview(Order $order, array $lines, string $amount): array;

    /**
     * Allocate + create refunds inside a transaction, then process each leg
     * outside that transaction.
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
    ): array;

    public function process(Refund $refund): Refund;

    public function settle(Refund $refund, object $actor, ?string $comment = null): Refund;

    public function markSucceeded(Refund $refund, ?string $providerRefundId = null, ?object $actor = null): Refund;

    public function markFailed(Refund $refund, ?string $failureReason = null, ?object $actor = null): Refund;

    /**
     * Pending (online) refund for a payment, optionally matched by gateway reference.
     */
    public function findPendingByPayment(int $paymentId, ?string $providerRefundId = null): ?Refund;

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
