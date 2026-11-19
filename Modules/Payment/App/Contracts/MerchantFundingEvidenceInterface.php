<?php

declare(strict_types=1);

namespace Modules\Payment\App\Contracts;

use Modules\Order\App\Models\Order;
use Modules\Payment\App\Models\Payment;

interface MerchantFundingEvidenceInterface
{
    public function observePayment(Payment $payment, bool $isNew = false): void;

    public function observeOrder(Order $order, bool $isNew = false): void;
}
