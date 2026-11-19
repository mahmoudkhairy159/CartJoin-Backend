<?php

declare(strict_types=1);

namespace Modules\Payment\App\Observers;

use Modules\Order\App\Models\Order;
use Modules\Payment\App\Contracts\CohortFundingEvidenceInterface;

final class CohortOrderFundingObserver
{
    public function __construct(private readonly CohortFundingEvidenceInterface $evidence) {}

    public function created(Order $order): void
    {
        $this->evidence->observeOrder($order, true);
    }

    public function updated(Order $order): void
    {
        $this->evidence->observeOrder($order);
    }
}
