<?php

declare(strict_types=1);

namespace Modules\Payment\App\Contracts;

use Carbon\CarbonInterface;

interface CohortFundingReadInterface
{
    /** @return array{state: 'qualified'|'unpaid'|'unknown_time'|'unknown_provenance'|'test', paid_at: ?string, settled_order_ids?: list<int>} */
    public function forPurchase(int $tenantId, ?int $invoiceId, ?int $orderId, CarbonInterface $asOf): array;
}
