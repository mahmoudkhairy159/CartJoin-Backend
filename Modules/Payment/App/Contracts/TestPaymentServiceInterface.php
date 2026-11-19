<?php

declare(strict_types=1);

namespace Modules\Payment\App\Contracts;

use Modules\Payment\App\Models\Payment;

interface TestPaymentServiceInterface
{
    public function simulate(int $paymentId, int $userId, string $eventId, string $outcome): Payment;

    /**
     * Confirm or decline one ALREADY-DISPATCHED test refund leg by feeding a
     * durable payment event through the shared webhook pipeline
     * (event row → processWebhookEvent → routeRefundWebhook). It never
     * creates money, refunds or headroom and never mutates refund status
     * directly.
     *
     * @return array{payment_id: int, refund_id: int, order_id: int, status: int, status_label: string, amount: string}
     */
    public function simulateRefund(int $paymentId, int $refundId, int $userId, string $eventId, string $outcome): array;
}
