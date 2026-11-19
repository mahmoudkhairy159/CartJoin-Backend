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
        if (($quote->source['resolved'] ?? true) === false) {
            return $quote;
        }

        $result = $this->resolver->evaluate(
            $quote->variantId, $ctx->tenantId, $ctx->evaluatedAt(), $ctx->quantity,
            $ctx->guestBuyer ? null : $ctx->userId,
        );

        if (! $result) {
            return $quote->withSource('flash_sale', ['applied' => false]);
        }

        $salePrice = $ctx->catalogCurrency?->price($result->salePrice) ?? $result->salePrice;
        $salePerUnit = new Money($salePrice, $ctx->currency);
        $newGross = $salePerUnit->mul((string) $ctx->quantity);
        $flashDiscount = $quote->base->sub($newGross)->clampToZero();
        $reason = $result->reason;
        $contractLimit = $quote->contractedDiscountLimit();
        if ($reason === null && $contractLimit !== null && bccomp($flashDiscount->amount, $contractLimit, 2) > 0) {
            $reason = 'campaign_unavailable';
        }
        if ($ctx->currency !== (string) config('cart.default_currency', 'USD') && $ctx->catalogCurrency === null) {
            $reason = 'campaign_unavailable';
        }
        if ($reason === null && $flashDiscount->isZero()) {
            $reason = 'better_price_available';
        }
        if ($reason === null && $result->maximumUnitMarkdown !== null) {
            $maximum = $ctx->catalogCurrency?->price($result->maximumUnitMarkdown) ?? $result->maximumUnitMarkdown;
            if ($flashDiscount->cmp((new Money($maximum, $ctx->currency))->mul((string) $ctx->quantity)) > 0) {
                $reason = 'campaign_unavailable';
            }
        }
        $offer = [
            'campaign_id' => $result->flashSaleId,
            'enrollment_id' => $result->flashSaleProductId,
            'sale_price' => $salePrice,
            'remaining_quantity' => $result->remainingQuantity,
            'per_buyer_limit' => $result->perBuyerLimit,
            'starts_at' => $result->startsAt,
            'ends_at' => $result->endsAt,
            'applied' => $reason === null,
            'reason' => $reason,
        ];
        if ($reason !== null) {
            return $quote->withSource('flash_sale', ['applied' => false, 'offer' => $offer, 'reason' => $reason]);
        }

        $cumulativeDiscount = $quote->discount->add($flashDiscount);

        return $quote->withAmounts(
            gross: $newGross,
            discount: $cumulativeDiscount,
        )->withSource('flash_sale', [
            'applied' => true,
            'flash_sale_id' => $result->flashSaleId,
            'flash_sale_product_id' => $result->flashSaleProductId,
            'sale_price' => $salePrice,
            'base_currency_sale_price' => $result->salePrice,
            'discount_amount' => $flashDiscount->amount,
            'allows_stacking' => $result->allowsStacking,
            'offer' => $offer,
            'rule' => 'replace_gross',
        ]);
    }
}
