<?php

declare(strict_types=1);

namespace Modules\Payment\App\Observers;

use Modules\Payment\App\Contracts\OrderOperationsPaymentEvidenceInterface;
use Modules\Payment\App\Models\Payment;

final readonly class OrderOperationsPaymentObserver
{
    public function __construct(private OrderOperationsPaymentEvidenceInterface $evidence) {}

    public function created(Payment $payment): void
    {
        $this->evidence->observe($payment, true);
    }

    public function updated(Payment $payment): void
    {
        $this->evidence->observe($payment, false);
    }
}
