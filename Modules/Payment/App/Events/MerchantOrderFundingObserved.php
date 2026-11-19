<?php

declare(strict_types=1);

namespace Modules\Payment\App\Events;

/** IDs only. Consumers must recheck the retained read port; dispatch is not proof of payment. */
final readonly class MerchantOrderFundingObserved
{
    public function __construct(public int $tenantId, public array $orderIds) {}
}
