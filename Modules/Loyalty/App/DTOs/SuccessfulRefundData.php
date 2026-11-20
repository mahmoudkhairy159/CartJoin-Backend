<?php

declare(strict_types=1);

namespace Modules\Loyalty\App\DTOs;

final readonly class SuccessfulRefundData
{
    /**
     * @param  array<int, RefundItemData>  $items
     */
    public function __construct(
        public int $tenantId,
        public int $orderId,
        public ?int $refundId,
        public int $currencyId,
        public array $items,
        public string $refundAmount,
        public ?string $sourceEventKey = null,
        public bool $isOrderFullyRefunded = false,
        public bool $restoreOnly = false,
        public ?array $cumulativeItems = null,
    ) {}
}
