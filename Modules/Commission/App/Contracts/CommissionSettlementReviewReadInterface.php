<?php

declare(strict_types=1);

namespace Modules\Commission\App\Contracts;

use Modules\Commission\App\Exceptions\CommissionSettlementSourceHold;

interface CommissionSettlementReviewReadInterface
{
    public function fundedCaptureHold(int $tenantId, int $vendorId, int $currencyId, string $from, string $to): ?CommissionSettlementSourceHold;

    public function hasRepairedCapture(int $tenantId, int $vendorId, int $currencyId, int $orderId, int $orderItemId): bool;

    public function hasProvenFeeReversal(int $tenantId, int $vendorId, int $currencyId, int $sourceId): bool;

    /** @return list<array{tenant_id:int,vendor_id:int,currency_id:int,source_id:int,order_id:int,order_item_id:int}> */
    public function subsidyReviewPage(int $afterId, int $limit): array;

    public function hasClearedSubsidyReview(int $tenantId, int $vendorId, int $currencyId, int $sourceId): bool;
}
