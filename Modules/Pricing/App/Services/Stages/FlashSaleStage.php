<?php

declare(strict_types=1);

namespace Modules\Pricing\App\Services\Stages;

use Modules\FlashSale\App\Contracts\FlashSalePriceResolverInterface;
use Modules\Pricing\App\DTOs\Money;
use Modules\Pricing\App\DTOs\PriceContext;
use Modules\Pricing\App\DTOs\PriceQuote;

/**
 * Stage 3: apply an active flash-sale override when the variant is eligible.
 *
 * Delegates to FlashSalePriceResolverInterface (owned by the FlashSale module)
 * so this stage carries no direct dependency on FlashSale Eloquent models.
 */
class FlashSaleStage implements PriceStage
{
    public function __construct(
        private readonly FlashSalePriceResolverInterface $resolver,
    ) {}

    public function __invoke(PriceQuote $quote, PriceContext $ctx): PriceQuote
    {
        $result = $this->resolver->resolve($quote->variantId, $ctx->tenantId, $ctx->evaluatedAt());

        if (! $result) {
            return $quote->withSource('flash_sale', ['applied' => false]);
        }

        $salePerUnit = new Money((string) $result->salePrice, $ctx->currency);
        $newGross = $salePerUnit->mul((string) $ctx->quantity);
        // base is already a line amount (unit × qty, set by BasePriceStage).
        $flashDiscount = $quote->base->sub($newGross)->clampToZero();
        $cumulativeDiscount = $quote->discount->add($flashDiscount);

        return $quote->withAmounts(
            gross: $newGross,
            discount: $cumulativeDiscount,
        )->withSource('flash_sale', [
            'applied' => true,
            'flash_sale_id' => $result->flashSaleId,
            'flash_sale_product_id' => $result->flashSaleProductId,
            'sale_price' => $result->salePrice,
            'discount_amount' => $flashDiscount->amount,
            'rule' => 'replace_gross',
        ]);
    }
}
