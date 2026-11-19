<?php

declare(strict_types=1);

namespace Modules\Payment\App\Observers;

use Modules\Payment\App\Contracts\OrderOperationsPaymentEvidenceInterface;
use Modules\Payment\App\Models\Payment;
use Modules\Payment\App\Models\PaymentIntent;

final readonly class OrderOperationsPaymentIntentObserver
{
    public function __construct(private OrderOperationsPaymentEvidenceInterface $evidence) {}

    public function updated(PaymentIntent $intent): void
    {
        if (! $intent->wasChanged(['tenant_id', 'invoice_id', 'order_id', 'currency_id', 'metadata', 'provider_intent_id'])) {
            return;
        }
        Payment::query()->where('tenant_id', $intent->tenant_id)->where('payment_intent_id', $intent->id)
            ->each(fn (Payment $payment) => $this->evidence->observe($payment, false), 100);
    }
}
