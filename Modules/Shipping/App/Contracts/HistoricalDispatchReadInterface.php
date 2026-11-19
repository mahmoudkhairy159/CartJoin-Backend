<?php

declare(strict_types=1);

namespace Modules\Shipping\App\Contracts;

use Carbon\CarbonImmutable;

interface HistoricalDispatchReadInterface
{
    /**
     * @param  list<int>  $orderIds
     * @return array<int,array{state:string,occurred_at:?string,recorded_at:?string,timing_source:string,first_handoff_at:?string,handoff_state:string,is_test:bool,coverage_complete:bool,reason:?string}>
     */
    public function forOrders(int $tenantId, array $orderIds, CarbonImmutable $knowledgeAsOf): array;
}
