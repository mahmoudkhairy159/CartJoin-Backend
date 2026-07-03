<?php

declare(strict_types=1);

namespace Modules\Pricing\App\Services\Stages;

use Illuminate\Support\Facades\Log;
use Modules\PriceList\App\Models\PriceList;
use Modules\PriceList\App\Models\PriceListItem;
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
 * currency) → tiered product_prices row (REGULAR type, current window) →
 * variant.price fallback. Records the winning source in `source.base`.
 *
 * @todo refactor when Modules\PriceList ships PriceListResolverInterface —
 *       replace the direct PriceList/PriceListItem query with a contract call.
 */
class BasePriceStage implements PriceStage
{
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
        [$unit, $rule] = $this->resolveUnit($ctx, $quote->variantId);

        $base = new Money((string) $unit, $currency);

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
    private function resolveUnit(PriceContext $ctx, int $variantId): array
    {
        // 1. Active price-list override for the context's user group.
        $listPrice = $this->resolvePriceListOverride($ctx, $variantId);
        if ($listPrice !== null) {
            return [$listPrice, 'price_list'];
        }

        // 2. Tiered product_prices REGULAR row, current validity window.
        $tier = ProductPrice::query()
            ->where('variant_id', $variantId)
            ->where('tenant_id', $ctx->tenantId)
            ->when(
                $ctx->vendorId !== null,
                fn ($q) => $q->where('vendor_id', $ctx->vendorId),
                fn ($q) => $q->whereNull('vendor_id')
            )
            ->where('type', ProductPriceType::REGULAR)
            ->where('min_quantity', '<=', $ctx->quantity)
            ->where(function ($q) use ($ctx) {
                $q->whereNull('start_at')->orWhere('start_at', '<=', $ctx->evaluatedAt());
            })
            ->where(function ($q) use ($ctx) {
                $q->whereNull('end_at')->orWhere('end_at', '>=', $ctx->evaluatedAt());
            })
            ->orderByDesc('min_quantity')
            ->value('price');

        if ($tier !== null) {
            return [(string) $tier, 'product_price.tier'];
        }

        // 3. Fallback: variant.price.
        $variantPrice = ProductVariant::query()
            ->where('id', $variantId)
            ->value('price');

        if ($variantPrice === null) {
            Log::warning('BasePriceStage: variant not found', ['variant_id' => $variantId]);

            return ['0.00', 'missing_variant'];
        }

        return [(string) $variantPrice, 'variant.price'];
    }

    private function resolvePriceListOverride(PriceContext $ctx, int $variantId): ?string
    {
        $list = PriceList::query()
            ->where('tenant_id', $ctx->tenantId)
            ->where('is_active', true)
            ->where('currency', $ctx->currency)
            ->when($ctx->userGroupId, fn ($q) => $q->where('user_group_id', $ctx->userGroupId))
            ->where(function ($q) use ($ctx) {
                $q->whereNull('valid_from')->orWhere('valid_from', '<=', $ctx->evaluatedAt());
            })
            ->where(function ($q) use ($ctx) {
                $q->whereNull('valid_to')->orWhere('valid_to', '>=', $ctx->evaluatedAt());
            })
            ->orderByDesc('id')
            ->first();

        if (! $list) {
            return null;
        }

        $item = PriceListItem::query()
            ->where('price_list_id', $list->id)
            ->where('variant_id', $variantId)
            ->value('price');

        return $item !== null ? (string) $item : null;
    }
}
