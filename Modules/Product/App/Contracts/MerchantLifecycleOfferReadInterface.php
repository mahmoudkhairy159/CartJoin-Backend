<?php

declare(strict_types=1);

namespace Modules\Product\App\Contracts;

use Carbon\CarbonImmutable;

interface MerchantLifecycleOfferReadInterface
{
    /**
     * Frozen original merchant scope and independent occurrence/knowledge clocks.
     * An observed fact need not establish the first-ever time; see planning35.
     *
     * @return array{eligible_offer:array{state:string,occurred_at:?string,recorded_at:?string,first_proven:bool,coverage_complete:bool},coverage:array}
     */
    public function forMerchant(int $tenantId, ?int $vendorId, CarbonImmutable $inceptionAt, CarbonImmutable $knowledgeAsOf): array;
}
