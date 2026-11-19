<?php

declare(strict_types=1);

namespace Modules\Order\App\DTOs;

final readonly class PaidOrderItemBasisData
{
    public function __construct(
        public int $orderItemId,
        public int $quantity,
        public string $lineGross,
        public string $couponDiscount,
        public string $loyaltyDiscount,
        public string $paidGross,
        public string $taxAmount,
        public string $lineDiscount,
        public string $tenantCouponFunding = '0.00',
        public string $tenantPriceListFunding = '0.00',
    ) {}
}
