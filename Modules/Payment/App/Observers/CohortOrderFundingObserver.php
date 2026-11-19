<?php

declare(strict_types=1);

namespace Modules\Payment\App\Observers;

use Modules\Order\App\Models\Order;
use Modules\Payment\App\Contracts\CohortFundingEvidenceInterface;
use Modules\Payment\App\Contracts\MerchantFundingEvidenceInterface;

final class CohortOrderFundingObserver
{
    public function __construct(private readonly CohortFundingEvidenceInterface $evidence, private readonly MerchantFundingEvidenceInterface $merchantFunding) {}

    public function created(Order $order): void
    {
        if ($order->isReplacement()) {
            return;
        }
        $this->evidence->observeOrder($order, true);
        $this->merchantFunding->observeOrder($order, true);
    }

    public function updated(Order $order): void
    {
        if ($order->isReplacement()) {
            return;
        }
        $this->evidence->observeOrder($order);
        $this->merchantFunding->observeOrder($order);
    }
}
