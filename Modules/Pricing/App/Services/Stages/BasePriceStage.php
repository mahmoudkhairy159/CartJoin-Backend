<?php

declare(strict_types=1);

namespace Modules\Pricing\App\Services\Stages;

use DateTimeInterface;
use Illuminate\Support\Facades\Log;
use Modules\PriceList\App\Contracts\PriceListResolverInterface;
use Modules\Pricing\App\Contracts\ProductPriceRepositoryInterface;
use Modules\Pricing\App\DTOs\Money;
use Modules\Pricing\App\DTOs\PriceContext;
use Modules\Pricing\App\DTOs\PriceQuote;

/**
 * Stage 2: resolve the base unit price.
 *
 * Order: active price-list override (matching the context's user group /
 * currency) → eligible vendor tier in pilot stores → regular tenant tier →
 * variant.price fallback.
 *
 * PriceList supplies overrides. Pricing owns regular tiers, vendor eligibility
 * and the fallback to the scoped variant's price.
 */
class BasePriceStage implements PriceStage
{
    public function __construct(
        private readonly PriceListResolverInterface $priceListResolver,
        private readonly ProductPriceRepositoryInterface $prices,
    ) {}

    public function __invoke(PriceQuote $quote, PriceContext $ctx): PriceQuote
    {
        // Respect the stage-1 tenant/vendor visibility gate. If the resolver
        // short-circuited with an unresolved seed (wrong tenant / missing
        // variant), downstream stages must not re-query and leak cross-tenant
        // data (constitution Principle I).
        if (($quote->source['resolved'] ?? true) === false) {
            return $quote;
        }

        $currency = $ctx->currency;
        $variantId = $quote->variantId;
        $evaluatedAt = $ctx->evaluatedAt();
        $listPrice = $ctx->preloadedPriceListPrices !== null
            ? ($ctx->preloadedPriceListPrices[$variantId] ?? null)
            : $this->priceListResolver->resolve($variantId, $ctx->tenantId, $currency, $ctx->userId, $ctx->quantity, $evaluatedAt, $ctx->contractBuyer);

        if ($listPrice?->price !== null) {
            [$unit, $rule] = [$listPrice->price, 'price_list'];
        } else {
            [$regularUnit, $rule] = $this->resolveRegularUnit($ctx, $variantId, $evaluatedAt);
            $adjustment = $listPrice?->percentageAdjustment;
            if ($adjustment !== null) {
                $rule = 'price_list';
                $factor = bcdiv(bcadd('100', $adjustment, 4), '100', 6);
                $regularUnit = bcmul($regularUnit, $factor, 8);
            }
            $unit = $ctx->catalogCurrency?->price($regularUnit)
                ?? ($adjustment === null ? $regularUnit : bcadd($regularUnit, '0.005', 2));
        }

        if ($listPrice?->priceListItemId !== null && $listPrice->priceListRevision !== null && $listPrice->selectionRule !== null) {
            $quote = $quote->withPriceListSnapshot([
                'price_list_id' => $listPrice->priceListId,
                'price_list_item_id' => $listPrice->priceListItemId,
                'price_list_revision' => $listPrice->priceListRevision,
                'price_list_version_id' => $listPrice->versionId,
                'minimum_quantity' => $listPrice->minimumQuantity,
                'selection_rule' => $listPrice->selectionRule,
                'unit_amount' => $unit,
                'currency' => $currency,
                'evaluated_at' => $evaluatedAt->format(DateTimeInterface::RFC3339_EXTENDED),
                ...($listPrice->vendorAgreement === null ? [] : ['vendor_agreement' => $listPrice->vendorAgreement]),
            ]);
        }

        // base/gross are LINE amounts (unit × quantity). Every downstream
        // stage (flash-sale replace, promotion/coupon compounding, tax) and
        // CartService::recalculate assume the quote describes the whole line;
        // a per-unit base here silently ignored quantity everywhere except
        // the flash-sale stage (cart line for qty 3 billed 1× the price).
        $base = (new Money((string) $unit, $currency))->mul((string) $ctx->quantity);

        // gross starts at base; later stages may replace it (flash sale) or
        // compound-discount it (promotion/coupon).
        return $quote->withAmounts(
            base: $base,
            gross: $base,
            discount: Money::zero($currency),
        )->withSource('base', [
            'variant_id' => $quote->variantId,
            'unit_price' => $unit,
            'quantity' => $ctx->quantity,
            'rule' => $rule,
        ]);
    }

    /**
     * Resolve the per-unit price string for the variant in the given context.
     * Returns [price, sourceRule].
     *
     * @return array{0:string,1:string}
     */
    private function resolveRegularUnit(PriceContext $ctx, int $variantId, DateTimeInterface $evaluatedAt): array
    {
        $tier = $this->prices->regularTier($ctx, $variantId, $evaluatedAt, $this->vendorTiersEnabled($ctx->tenantId));

        if ($tier !== null) {
            return [(string) $tier, 'product_price.tier'];
        }

        $variantPrice = $this->prices->variantPrice($ctx->tenantId, $variantId);

        if ($variantPrice === null) {
            Log::warning('BasePriceStage: variant not found', ['variant_id' => $variantId]);

            return ['0.00', 'missing_variant'];
        }

        return [(string) $variantPrice, 'variant.price'];
    }

    private function vendorTiersEnabled(int $tenantId): bool
    {
        $tenants = array_map('trim', explode(',', (string) config('pricing.vendor_tier_tenants', '')));

        return in_array('*', $tenants, true) || in_array((string) $tenantId, $tenants, true);
    }
}
