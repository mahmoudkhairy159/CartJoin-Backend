<?php

declare(strict_types=1);

namespace Modules\Wallet\App\DTOs\Refund;

use Modules\Refund\App\Enums\RefundDestination;

/**
 * Successful refund DTO mapped from Refund item/order facts (T038 / T088).
 *
 * @param  array<int, array{refund_item_id: int, order_item_id: int, quantity: int, net_amount: string, tax_amount: string, original_line_amount: string, prior_settled_gross?: string}>  $items
 */
final readonly class SuccessfulWalletRefundData
{
    public function __construct(
        public int $tenantId,
        public int $userId,
        public int $orderId,
        public int $refundId,
        public int $currencyId,
        public RefundDestination $destination,
        public string $successfulTotal,
        public array $items,
        public string $correlationId,
        public bool $expectedWalletTender = false,
        public string $shippingAmount = '0.00',
    ) {}
}
