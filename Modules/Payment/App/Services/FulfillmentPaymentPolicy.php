<?php

declare(strict_types=1);

namespace Modules\Payment\App\Services;

use Modules\Order\App\Contracts\FulfillmentPaymentPolicyInterface;
use Modules\Order\App\Enums\PaymentStatus as OrderPaymentStatus;
use Modules\Order\App\Models\Order;
use Modules\Payment\App\Contracts\PaymentRepositoryInterface;
use Modules\Payment\App\Enums\PaymentGatewayProvider;
use Modules\Payment\App\Enums\PaymentStatus;

final class FulfillmentPaymentPolicy implements FulfillmentPaymentPolicyInterface
{
    public function __construct(private readonly PaymentRepositoryInterface $payments) {}

    public function mayRelease(Order $order): bool
    {
        if (in_array($order->payment_status, [OrderPaymentStatus::PAID, OrderPaymentStatus::PARTIAL_REFUND], true)) {
            return $order->settlement_completed_at !== null && $order->settlement_review_at === null;
        }
        if (! in_array($order->payment_status, [OrderPaymentStatus::PENDING, OrderPaymentStatus::AWAITING_CONFIRMATION], true)) {
            return false;
        }
        $payment = $this->payments->latestForFulfillment($order);

        return $payment !== null && $payment->provider === PaymentGatewayProvider::COD
            && in_array($payment->status, [PaymentStatus::PENDING, PaymentStatus::AWAITING_CONFIRMATION], true)
            && (int) $payment->currency_id === (int) $order->currency_id
            && bccomp((string) $payment->amount, '0.00', 2) > 0
            && bccomp((string) $payment->amount, $this->payments->expectedFulfillmentAmount($order, $payment), 2) === 0;
    }
}
