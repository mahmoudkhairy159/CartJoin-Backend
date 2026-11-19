<?php

declare(strict_types=1);

namespace Modules\Pricing\App\Services\Stages;

use DateTimeInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Log;
use Modules\PriceList\App\Contracts\PriceListResolverInterface;
use Modules\Pricing\App\DTOs\Money;
use Modules\Pricing\App\DTOs\PriceContext;
use Modules\Pricing\App\DTOs\PriceQuote;
use Modules\Pricing\App\Enums\ProductPriceType;
use Modules\Pricing\App\Models\ProductPrice;
use Modules\Product\App\Models\ProductVariant;

/**
 * Stage 2: resolve the base unit price.
 *
 * Order: active price-list override (matching the context's user group /
 * currency) → eligible vendor tier in pilot stores → regular tenant tier →
 * variant.price fallback.
 *
 * Delegates to PriceListResolverInterface (owned by the PriceList module) so
 * this stage carries no direct dependency on PriceList Eloquent models. The
 * product_prices tier lookup and the variant fallback stay here — that is
 * Pricing's own data.
 */
class BasePriceStage implements PriceStage
{
    public function __construct(
        private readonly PriceListResolverInterface $priceListResolver,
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
        $tiers = ProductPrice::query()
            ->where('variant_id', $variantId)
            ->where('tenant_id', $ctx->tenantId)
            ->where('type', ProductPriceType::REGULAR)
            ->where('min_quantity', '<=', $ctx->quantity)
            ->where(fn (Builder $query) => $query->whereNull('start_at')->orWhere('start_at', '<=', $evaluatedAt))
            ->where(fn (Builder $query) => $query->whereNull('end_at')->orWhere('end_at', '>=', $evaluatedAt));

        if ($ctx->vendorId !== null && $this->vendorTiersEnabled($ctx->tenantId)) {
            $tiers->where(fn (Builder $query) => $query->whereNull('vendor_id')->orWhere(
                fn (Builder $vendor) => $vendor->where('vendor_id', $ctx->vendorId)->whereHas('variant',
                    fn (Builder $variant) => $variant->where('product_variants.tenant_id', $ctx->tenantId)
                        ->matchingShopOptions([])
                        ->whereHas('product', fn (Builder $product) => $product->where('products.tenant_id', $ctx->tenantId)
                            ->where('products.vendor_id', $ctx->vendorId)->published())),
            ));
            $tiers->orderByRaw('CASE WHEN vendor_id IS NULL THEN 0 ELSE 1 END DESC');
        } else {
            $tiers->whereNull('vendor_id');
        }

        $tier = $tiers->orderByDesc('min_quantity')->value('price');

        if ($tier !== null) {
            return [(string) $tier, 'product_price.tier'];
        }

        // 3. Fallback: variant.price.
        $variantPrice = ProductVariant::query()
            ->where('id', $variantId)
            ->where('tenant_id', $ctx->tenantId)
            ->value('price');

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
