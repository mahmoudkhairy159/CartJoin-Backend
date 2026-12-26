<?php

declare(strict_types=1);

namespace Modules\Refund\App\Services;

use Modules\Refund\App\Contracts\RefundRepositoryInterface;
use Modules\Refund\App\Contracts\TestRefundConfirmationReadInterface;
use Modules\Refund\App\DTOs\RefundTestConfirmation;

/**
 * Read-only implementation of Payment's test-adapter confirmation port.
 *
 * Resolves the identity facts of a refund leg the local TestPaymobGateway
 * dispatched (deterministic CJTEST-REFUND- provider reference) for one buyer
 * on one payment. Buyer ownership runs through the refund's order
 * (`orders.user_id`) because refunds carry no user_id of their own, exactly
 * like the customer refund surface. The explicit tenant predicate is defence
 * in depth on top of the model's tenant scope.
 */
final class TestRefundConfirmationReadService implements TestRefundConfirmationReadInterface
{
    public function __construct(private readonly RefundRepositoryInterface $refunds) {}

    public function findDispatchedTestRefund(int $tenantId, int $paymentId, int $refundId, int $buyerId): ?RefundTestConfirmation
    {
        if ($tenantId < 1 || $paymentId < 1 || $refundId < 1 || $buyerId < 1) {
            return null;
        }

        $refund = $this->refunds->findDispatchedTestRefund($tenantId, $paymentId, $refundId, $buyerId);

        if ($refund === null) {
            return null;
        }

        return new RefundTestConfirmation(
            refundId: (int) $refund->id,
            tenantId: (int) $refund->tenant_id,
            orderId: (int) $refund->order_id,
            paymentId: (int) $refund->payment_id,
            providerRefundId: (string) $refund->provider_refund_id,
            amount: (string) $refund->amount,
            status: (int) $refund->status->value,
        );
    }
}
