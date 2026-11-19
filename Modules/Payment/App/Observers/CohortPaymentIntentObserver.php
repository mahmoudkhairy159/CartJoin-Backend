<?php

declare(strict_types=1);

namespace Modules\Payment\App\Observers;

use Modules\Payment\App\Contracts\CohortFundingEvidenceInterface;
use Modules\Payment\App\Models\Payment;
use Modules\Payment\App\Models\PaymentIntent;

final class CohortPaymentIntentObserver
{
    public function __construct(private readonly CohortFundingEvidenceInterface $evidence) {}

    public function saved(PaymentIntent $intent): void
    {
        if (! str_starts_with((string) $intent->provider_intent_id, 'CJTEST-')
            && ! in_array($intent->metadata['is_test'] ?? false, [true, 1, '1'], true)) {
            return;
        }
        Payment::query()->where('tenant_id', $intent->tenant_id)->where('payment_intent_id', $intent->id)
            ->each(fn (Payment $payment) => $this->evidence->observePayment($payment), 100);
    }
}
