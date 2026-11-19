<?php

declare(strict_types=1);

namespace Modules\Payment\App\Observers;

use Modules\Payment\App\Contracts\CohortFundingEvidenceInterface;
use Modules\Payment\App\Contracts\MerchantFundingEvidenceInterface;
use Modules\Payment\App\Models\Payment;

final class CohortPaymentObserver
{
    public function __construct(private readonly CohortFundingEvidenceInterface $evidence, private readonly MerchantFundingEvidenceInterface $merchantFunding) {}

    public function created(Payment $payment): void
    {
        $this->evidence->observePayment($payment, true);
        $this->merchantFunding->observePayment($payment, true);
    }

    public function updated(Payment $payment): void
    {
        $this->evidence->observePayment($payment);
        $this->merchantFunding->observePayment($payment);
    }
}
