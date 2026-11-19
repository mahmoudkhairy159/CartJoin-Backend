<?php

declare(strict_types=1);

namespace Modules\Refund\App\DTOs;

/**
 * Immutable identity facts of one dispatched test-adapter refund leg.
 * Carries no commands — it is evidence for a confirmation decision, never
 * a mutation request, and deliberately omits gateway internals that the
 * customer surface must not expose (only Payment's trusted pipeline reads
 * provider_refund_id from it).
 */
final readonly class RefundTestConfirmation
{
    public function __construct(
        public readonly int $refundId,
        public readonly int $tenantId,
        public readonly int $orderId,
        public readonly int $paymentId,
        public readonly string $providerRefundId,
        public readonly string $amount,
        public readonly int $status,
    ) {}
}
