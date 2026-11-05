<?php

declare(strict_types=1);

namespace Modules\Commission\App\Queries;

use Illuminate\Support\Facades\DB;
use Modules\Commission\App\Support\CommissionMath;

/**
 * Commission grouped by product category (via the product hop).
 *
 * A product does **not** carry a `category_id` column: the association is the
 * many-to-many `product_category` pivot, whose `is_primary` flag marks the one
 * category `ProductService::syncCategories()` treats as canonical. Grouping by
 * `products.category_id` therefore failed outright with
 * `SQLSTATE[42S22] Unknown column 'products.category_id'`.
 *
 * The pivot cannot be joined directly either: a product with N categories would
 * fan out into N commission rows and inflate `SUM(commission_amount)`. So we
 * collapse the pivot to exactly one row per product first — preferring the
 * primary category, falling back to the lowest category id when no row is
 * flagged (seeded/imported products) — and left-join that. Products with no
 * category at all keep a NULL `category_id`, which the report renders as its
 * uncategorised bucket rather than dropping the commission from the totals.
 */
final class CommissionByCategoryQuery
{
    /**
     * @return list<array<string, mixed>>
     */
    public function execute(int $tenantId, ?string $from = null, ?string $to = null): array
    {
        // One row per product: the primary category, else the lowest category id.
        $primaryCategory = DB::table('product_category')
            ->select(
                'product_id',
                DB::raw('COALESCE(MIN(CASE WHEN is_primary = 1 THEN category_id END), MIN(category_id)) as category_id')
            )
            ->groupBy('product_id');

        $query = DB::table('order_item_commissions')
            ->join('order_items', 'order_items.id', '=', 'order_item_commissions.order_item_id')
            ->leftJoinSub($primaryCategory, 'product_primary_category', 'product_primary_category.product_id', '=', 'order_items.product_id')
            ->where('order_item_commissions.tenant_id', $tenantId)
            ->select(
                'product_primary_category.category_id',
                DB::raw('COUNT(*) as commission_count'),
                DB::raw('SUM(order_item_commissions.commission_amount) as gross_commission')
            )
            ->groupBy('product_primary_category.category_id');

        if ($from !== null && $to !== null) {
            $query->whereBetween('order_item_commissions.created_at', [$from, $to]);
        }

        return $query->get()->map(fn ($row): array => [
            'category_id' => $row->category_id === null ? null : (int) $row->category_id,
            'commission_count' => (int) $row->commission_count,
            'gross_commission' => CommissionMath::normalizeScale($row->gross_commission),
        ])->all();
    }
}
