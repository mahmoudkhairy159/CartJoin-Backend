<?php

declare(strict_types=1);

namespace Modules\FlashSale\App\Services;

use Modules\FlashSale\App\Contracts\FlashSalePriceResolverInterface;
use Modules\FlashSale\App\DTOs\FlashSalePrice;
use Modules\FlashSale\App\Enums\FlashSaleStatus;
use Modules\FlashSale\App\Models\FlashSaleProduct;

class FlashSalePriceResolver implements FlashSalePriceResolverInterface
{
    public function resolve(int $variantId, int $tenantId, \DateTimeInterface $evaluatedAt): ?FlashSalePrice
    {
        $row = FlashSaleProduct::query()
            ->where('tenant_id', $tenantId)
            ->where('variant_id', $variantId)
            ->where('is_active', true)
            ->where(function ($q) {
                // null stock_limit = unlimited
                $q->whereNull('stock_limit')
                    ->orWhereColumn('sold_count', '<', 'stock_limit');
            })
            ->whereHas('flashSale', function ($q) use ($tenantId, $evaluatedAt) {
                $q->where('tenant_id', $tenantId)
                    ->where('status', FlashSaleStatus::ACTIVE)
                    ->where('starts_at', '<=', $evaluatedAt)
                    ->where('ends_at', '>=', $evaluatedAt);
            })
            ->first();

        if (! $row) {
            return null;
        }

        return new FlashSalePrice(
            salePrice: (string) $row->sale_price,
            flashSaleId: $row->flash_sale_id,
            flashSaleProductId: $row->id,
        );
    }
}
