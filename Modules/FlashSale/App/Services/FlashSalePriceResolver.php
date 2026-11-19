<?php

declare(strict_types=1);

namespace Modules\FlashSale\App\Services;

use Modules\FlashSale\App\Contracts\FlashSaleAllocationInterface;
use Modules\FlashSale\App\Contracts\FlashSalePriceResolverInterface;
use Modules\FlashSale\App\DTOs\FlashSalePrice;
use Modules\FlashSale\App\Models\FlashSale;
use Modules\FlashSale\App\Models\FlashSaleProduct;

class FlashSalePriceResolver implements FlashSalePriceResolverInterface
{
    public function __construct(private readonly FlashSaleAllocationInterface $allocations) {}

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

        $row = FlashSaleProduct::query()
            ->with('flashSale')
            ->where('tenant_id', $tenantId)
            ->where('variant_id', $variantId)
            ->where('is_active', true)
            ->whereNull('archived_at')
            ->withCurrentVendorApproval()
            ->whereHas('variant', fn ($variant) => $variant->where('tenant_id', $tenantId)->where('is_active', 1)
                ->whereHas('product', fn ($product) => $product->where('tenant_id', $tenantId)->published()))
            ->whereHas('flashSale', fn ($sale) => $sale->where('tenant_id', $tenantId)->liveAt($evaluatedAt))
            ->orderBy(FlashSale::query()->select('starts_at')->where('flash_sales.tenant_id', $tenantId)
                ->whereColumn('flash_sales.id', 'flash_sale_products.flash_sale_id'))
            ->orderBy('flash_sale_id')->orderBy('id')
            ->first();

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
