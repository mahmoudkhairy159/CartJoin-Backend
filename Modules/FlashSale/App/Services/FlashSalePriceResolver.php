<?php

declare(strict_types=1);

namespace Modules\FlashSale\App\Services;

use Modules\FlashSale\App\Contracts\FlashSaleAllocationInterface;
use Modules\FlashSale\App\Contracts\FlashSalePriceResolverInterface;
use Modules\FlashSale\App\Contracts\FlashSaleProductRepositoryInterface;
use Modules\FlashSale\App\DTOs\FlashSalePrice;

class FlashSalePriceResolver implements FlashSalePriceResolverInterface
{
    public function __construct(
        private readonly FlashSaleProductRepositoryInterface $products,
        private readonly FlashSaleAllocationInterface $allocations) {}

    public function resolve(int $variantId, int $tenantId, \DateTimeInterface $evaluatedAt): ?FlashSalePrice
    {
        $result = $this->evaluate($variantId, $tenantId, $evaluatedAt, 1, null);

        return $result?->reason === null ? $result : null;
    }

    public function evaluate(int $variantId, int $tenantId, \DateTimeInterface $evaluatedAt, int $quantity, ?int $buyerId): ?FlashSalePrice
    {
        if (! $this->allocations->enabledForTenant($tenantId)) {
            return null;
        }

        $row = $this->products->winningOffer($tenantId, $variantId, $evaluatedAt);

        if (! $row) {
            return null;
        }

        $remaining = $row->stock_limit === null ? null : max(0, $row->stock_limit - $row->sold_count
            - ($this->allocations->reservedQuantities($tenantId, [$row->id])[$row->id] ?? 0));
        $reason = match (true) {
            $remaining === 0 => 'sold_out',
            $remaining !== null && $remaining < $quantity => 'quantity_exceeds_remaining',
            $row->per_buyer_limit !== null && $buyerId === null => 'sign_in_required',
            $row->per_buyer_limit !== null
                && $this->allocations->buyerQuantity($tenantId, $row->id, $buyerId) + $quantity > $row->per_buyer_limit => 'buyer_limit_exceeded',
            default => null,
        };

        return new FlashSalePrice(
            salePrice: (string) $row->sale_price,
            flashSaleId: $row->flash_sale_id,
            flashSaleProductId: $row->id,
            remainingQuantity: $remaining,
            perBuyerLimit: $row->per_buyer_limit,
            allowsStacking: $row->flashSale->allows_stacking && ($row->allow_stacking ?? true),
            startsAt: $row->flashSale->starts_at?->toISOString(),
            endsAt: $row->flashSale->ends_at?->toISOString(),
            reason: $reason,
            maximumUnitMarkdown: $row->max_markdown_per_unit,
        );
    }
}
