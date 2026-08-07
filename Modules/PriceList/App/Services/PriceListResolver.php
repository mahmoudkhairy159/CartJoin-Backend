<?php

declare(strict_types=1);

namespace Modules\PriceList\App\Services;

use Illuminate\Support\Facades\DB;
use Modules\PriceList\App\Contracts\PriceListResolverInterface;
use Modules\PriceList\App\DTOs\PriceListPrice;
use Modules\PriceList\App\Models\PriceList;
use Modules\PriceList\App\Models\PriceListItem;

/**
 * Default PriceListResolverInterface implementation.
 *
 * Feature 074 (2026-08-07) closes the three defects the 036-pricing-audit
 * documented for a follow-up spec — this is that spec:
 *
 *  1. Currency resolution: the inherited predicate queried a non-existent
 *     `currency` column on `price_lists` (the table stores `currency_id`, FK
 *     to `currencies`). The lookup now resolves the FK from the incoming ISO
 *     `code` via the `currency` relationship, so overrides actually match.
 *  2. User-group resolution: `$userGroupId` was always `null` at every call
 *     site — nothing mapped a user to a group. The contract now takes
 *     `$userId` and group membership is resolved here, inside the data-owning
 *     module (constitution Principle II — consumers pass a scalar only).
 *  3. `min_quantity`: the column was missing; the item lookup now enforces
 *     `min_quantity <= $quantity`.
 *
 * Deterministic winner: `orderByDesc('id')` (latest list wins) when multiple
 * active, in-window lists target the same variant — matches the prior
 * behaviour and the doc's "recorded winner" requirement.
 */
class PriceListResolver implements PriceListResolverInterface
{
    public function resolve(
        int $variantId,
        int $tenantId,
        string $currency,
        ?int $userId,
        int $quantity,
        \DateTimeInterface $evaluatedAt,
    ): ?PriceListPrice {
        // Resolve the user's group ids within this tenant (empty for guests /
        // users with no membership). A tenant-wide list (NULL user_group_id)
        // is always a candidate for any user in the tenant.
        $groupIds = $userId !== null
            ? DB::table('user_group_members')
                ->join('user_groups', 'user_groups.id', '=', 'user_group_members.user_group_id')
                ->where('user_groups.tenant_id', $tenantId)
                ->where('user_group_members.user_id', $userId)
                ->pluck('user_group_members.user_group_id')
                ->all()
            : [];

        $list = PriceList::query()
            ->where('tenant_id', $tenantId)
            ->where('is_active', true)
            // Currency fix: match lists whose currency FK resolves to the
            // incoming ISO code (was a non-existent `currency` column).
            ->whereHas('currency', fn ($q) => $q->where('code', $currency))
            ->where(function ($q) use ($groupIds) {
                // Tenant-wide list (NULL user_group_id) OR a list targeting
                // one of the user's groups.
                $q->whereNull('user_group_id')->orWhereIn('user_group_id', $groupIds);
            })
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

        // Item lookup with min-quantity gating.
        $item = PriceListItem::query()
            ->where('price_list_id', $list->id)
            ->where('variant_id', $variantId)
            ->where(function ($q) use ($quantity) {
                // A NULL threshold (legacy rows not yet backfilled) is treated
                // as 1 — a single-unit line always meets it.
                $q->whereNull('min_quantity')->orWhere('min_quantity', '<=', $quantity);
            })
            ->value('price');

        return $item !== null
            ? new PriceListPrice(price: (string) $item, priceListId: (int) $list->id)
            : null;
    }
}
