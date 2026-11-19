<?php

declare(strict_types=1);

namespace Modules\Payment\App\Contracts;

use Carbon\CarbonImmutable;

interface OrderOperationsPaymentProvenanceReadInterface
{
    /**
     * Frozen Order-owned targets, never a lookup of today's invoice membership.
     *
     * @param  list<array{order_id:int,invoice_id:?int,placement_recorded_at?:?string}>  $targets
     * @return array<int,array{is_test:bool,provenance_known:bool,state:string}>
     */
    public function forOrders(int $tenantId, array $targets, CarbonImmutable $knowledgeAsOf): array;
}
