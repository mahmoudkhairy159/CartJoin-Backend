<?php

declare(strict_types=1);

namespace Modules\Pricing\App\Services\Stages;

use Modules\FlashSale\App\Models\FlashSale;
use Modules\FlashSale\App\Models\FlashSaleProduct;
use Modules\Pricing\App\DTOs\Money;
use Modules\Pricing\App\DTOs\PriceContext;
use Modules\Pricing\App\DTOs\PriceQuote;

/**
 * Stage 3: apply an active flash-sale override when the variant is eligible.
 *
 * Replaces the running gross with the flash-sale sale_price (per unit) × qty
 * if a flash sale is currently active, the variant is attached, stock hasn't
 * been exhausted, and the tenant matches. Records `source.flash_sale`.
 *
 * Per research.md R4: flash sale always applies when active; it replaces the
 * base gross (a single dominant discount), and downstream stages may stack
 * on top.
 *
 * @todo refactor when Modules\FlashSale ships FlashSaleResolverInterface —
 *       replace the direct FlashSale/FlashSaleProduct query with a contract
 *       call.
 */
class FlashSaleStage implements PriceStage
{
    public function __invoke(PriceQuote $quote, PriceContext $ctx): PriceQuote
    {
        $row = FlashSaleProduct::query()
            ->where('tenant_id', $ctx->tenantId)
            ->where('variant_id', $quote->variantId)
            ->where('is_active', true)
            ->whereColumn('sold_count', '<', 'stock_limit')
            ->whereHas('flashSale', function ($q) use ($ctx) {
                // flash_sales.status is a string enum ('active').
                $q->where('tenant_id', $ctx->tenantId)
                    ->where('status', 'active')
                    ->where('starts_at', '<=', $ctx->evaluatedAt())
                    ->where('ends_at', '>=', $ctx->evaluatedAt());
            })
            ->first();

        if (! $row) {
            return $quote->withSource('flash_sale', ['applied' => false]);
        }

        // Per-unit sale price replaces gross; discount = base - sale (per unit) × qty.
        $salePerUnit = new Money((string) $row->sale_price, $ctx->currency);
        $newGross = $salePerUnit->mul((string) $ctx->quantity);
        $baseQty = $quote->base->mul((string) $ctx->quantity);
        $flashDiscount = $baseQty->sub($newGross)->clampToZero();

        $cumulativeDiscount = $quote->discount->add($flashDiscount);

        return $quote->withAmounts(
            gross: $newGross,
            discount: $cumulativeDiscount,
        )->withSource('flash_sale', [
            'applied' => true,
            'flash_sale_id' => $row->flash_sale_id,
            'sale_price' => $row->sale_price,
            'discount_amount' => $flashDiscount->amount,
            'rule' => 'replace_gross',
        ]);
    }
}
