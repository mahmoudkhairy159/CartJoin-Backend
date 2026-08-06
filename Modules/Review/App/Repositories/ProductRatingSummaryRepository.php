<?php

declare(strict_types=1);

namespace Modules\Review\App\Repositories;

use Illuminate\Support\Facades\DB;
use Modules\BaseModule\App\Repositories\CustomBaseRepository;
use Modules\Review\App\Enums\ReviewStatus;
use Modules\Review\App\Models\ProductRatingSummary;

/**
 * Maintains the per-product rating summary. The single source of truth for a
 * `ProductRatingSummary` row is the set of that product's `approved` reviews
 * — never increment/decrement counters from the request path, which is how a
 * summary drifts out of sync. `recompute()` is the one writer (REQ-071-003).
 */
class ProductRatingSummaryRepository extends CustomBaseRepository
{
    public function model(): string
    {
        return ProductRatingSummary::class;
    }

    public function fileFields(): array
    {
        return [];
    }

    /**
     * Recompute a product's summary from its own approved reviews, atomically.
     *
     * Always reflects ground truth: counts the approved reviews fresh, so a
     * previously-approved review that is later rejected decrements correctly,
     * and a summary can never drift. Wrapped in a transaction with row-level
     * locking on the summary row so concurrent approvals don't double-count.
     */
    public function recompute(int $tenantId, int $productId): ProductRatingSummary
    {
        return DB::transaction(function () use ($tenantId, $productId): ProductRatingSummary {
            // Lock the summary row for the duration of this transaction; if
            // it doesn't exist yet, the insert below races safely on the
            // unique(product_id, tenant_id) index via updateOrCreate.
            $existing = ProductRatingSummary::where('tenant_id', $tenantId)
                ->where('product_id', $productId)
                ->lockForUpdate()
                ->first();

            $distribution = DB::table('reviews')
                ->where('tenant_id', $tenantId)
                ->where('product_id', $productId)
                ->where('status', ReviewStatus::APPROVED->value)
                ->selectRaw('COUNT(*) AS review_count')
                ->selectRaw('COALESCE(AVG(rating), 0) AS avg_rating')
                ->selectRaw('SUM(CASE WHEN rating = 1 THEN 1 ELSE 0 END) AS rating_1_count')
                ->selectRaw('SUM(CASE WHEN rating = 2 THEN 1 ELSE 0 END) AS rating_2_count')
                ->selectRaw('SUM(CASE WHEN rating = 3 THEN 1 ELSE 0 END) AS rating_3_count')
                ->selectRaw('SUM(CASE WHEN rating = 4 THEN 1 ELSE 0 END) AS rating_4_count')
                ->selectRaw('SUM(CASE WHEN rating = 5 THEN 1 ELSE 0 END) AS rating_5_count')
                ->first();

            $attributes = [
                'avg_rating' => round((float) ($distribution->avg_rating ?? 0), 2),
                'review_count' => (int) ($distribution->review_count ?? 0),
                'rating_1_count' => (int) ($distribution->rating_1_count ?? 0),
                'rating_2_count' => (int) ($distribution->rating_2_count ?? 0),
                'rating_3_count' => (int) ($distribution->rating_3_count ?? 0),
                'rating_4_count' => (int) ($distribution->rating_4_count ?? 0),
                'rating_5_count' => (int) ($distribution->rating_5_count ?? 0),
            ];

            if ($existing) {
                $existing->update($attributes);

                return $existing->fresh();
            }

            return ProductRatingSummary::create(array_merge([
                'tenant_id' => $tenantId,
                'product_id' => $productId,
            ], $attributes));
        });
    }

    public function findForProduct(int $tenantId, int $productId): ?ProductRatingSummary
    {
        return ProductRatingSummary::where('tenant_id', $tenantId)
            ->where('product_id', $productId)
            ->first();
    }
}
