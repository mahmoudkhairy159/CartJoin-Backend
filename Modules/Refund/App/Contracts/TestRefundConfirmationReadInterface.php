<?php

declare(strict_types=1);

namespace Modules\Refund\App\Contracts;

use Modules\Refund\App\DTOs\RefundTestConfirmation;

/**
 * Read-only cross-module port for Payment's local test adapter: the identity
 * facts of one refund leg that the TestPaymobGateway already dispatched (its
 * deterministic CJTEST-REFUND- reference) against one of this buyer's orders.
 *
 * The port is defined and implemented by Refund (the ledger owner) and
 * consumed lazily by Payment, mirroring the PaymentInitiatorInterface /
 * RefundServiceInterface boundaries between the two modules. It only READS —
 * it never creates refunds, money or headroom, and never mutates statuses.
 * Confirming a refund stays the exclusive job of Payment's durable
 * event → processWebhookEvent → routeRefundWebhook pipeline.
 */
interface TestRefundConfirmationReadInterface
{
    /**
     * Resolve one refund leg matching the exact (tenant, payment, refund,
     * buyer) identity that carries the dispatched test-adapter reference.
     * Any refund status may be read back so idempotent event replays can
     * report the recorded outcome; only the caller decides whether a
     * PENDING leg may be confirmed.
     */
    public function findDispatchedTestRefund(int $tenantId, int $paymentId, int $refundId, int $buyerId): ?RefundTestConfirmation;
}
