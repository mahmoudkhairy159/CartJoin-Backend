<?php

declare(strict_types=1);

namespace Modules\Payment\App\Contracts;

use Modules\Payment\App\Models\Payment;

interface OrderOperationsPaymentEvidenceInterface
{
    public function observe(Payment $payment, bool $isNew): void;
}
