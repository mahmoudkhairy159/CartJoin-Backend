<?php

declare(strict_types=1);

namespace Modules\PriceList\App\Services;

use Modules\PriceList\App\Contracts\PriceListResolverInterface;
use Modules\PriceList\App\DTOs\PriceListPrice;
use Modules\PriceList\App\Models\PriceList;
use Modules\PriceList\App\Models\PriceListItem;

/**
 * Default PriceListResolverInterface implementation.
 *
 * The query below was moved verbatim out of
 * Modules\Pricing\App\Services\Stages\BasePriceStage::resolvePriceListOverride()
 * by 036-pricing-audit. That audit is a dependency-direction refactor only, so
 * every predicate, the ordering and the null-handling are preserved exactly —
 * the computed quote for a given input must not change.
 *
 * KNOWN PRE-EXISTING DEFECT, deliberately carried over rather than fixed here:
 * the `currency` predicate targets a column that does not exist. `price_lists`
 * stores `currency_id` (FK to `currencies`), so this lookup raises an SQL error
 * on every base-price resolution. Fixing it would make price-list overrides
 * start applying for the first time — a real pricing-behaviour change, outside
 * this audit's scope. Reported to the human for a follow-up spec instead of
 * being silently changed under a refactor.
 */
class PriceListResolver implements PriceListResolverInterface
{
    public function resolve(
        int $variantId,
        int $tenantId,
        string $currency,
        ?int $userGroupId,
        \DateTimeInterface $evaluatedAt,
    ): ?PriceListPrice {
        $list = PriceList::query()
            ->where('tenant_id', $tenantId)
            ->where('is_active', true)
            ->where('currency', $currency)
            ->when($userGroupId, fn ($q) => $q->where('user_group_id', $userGroupId))
            ->where(function ($q) use ($evaluatedAt) {
                $q->whereNull('valid_from')->orWhere('valid_from', '<=', $evaluatedAt);
            })
            ->where(function ($q) use ($evaluatedAt) {
                $q->whereNull('valid_to')->orWhere('valid_to', '>=', $evaluatedAt);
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

        return $item !== null
            ? new PriceListPrice(price: (string) $item, priceListId: (int) $list->id)
            : null;
    }
}
