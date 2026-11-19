<?php

declare(strict_types=1);

namespace Modules\Order\App\Contracts;

use Carbon\CarbonImmutable;

interface MerchantLifecycleCommerceReadInterface
{
    /**
     * Funded commercial activity, complete dispatch and complete delivery are
     * independent retained milestones, never today's editable order status.
     *
     * @return array{milestones:array,activity_months:list<string>,coverage:array}
     */
    public function forMerchant(int $tenantId, ?int $vendorId, CarbonImmutable $inceptionAt, CarbonImmutable $knowledgeAsOf): array;
}
