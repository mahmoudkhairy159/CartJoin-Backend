<?php

declare(strict_types=1);

namespace Modules\Payment\App\Contracts;

use Carbon\CarbonImmutable;

interface MerchantFundingReadInterface
{
    public function rolloutAt(): ?string;

    /** At most 200 frozen Order IDs. Never reads mutable financial state. */
    public function forOrders(int $tenantId, array $orderIds, CarbonImmutable $knowledgeAsOf): array;

    /** Verified settlement for a zero-charge, store-funded invoice line. This proof is for finance review. */
    public function zeroChargeCouponProof(int $tenantId, int $orderId, CarbonImmutable $knowledgeAsOf): ?array;
}
