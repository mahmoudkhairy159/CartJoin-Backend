<?php

declare(strict_types=1);

namespace Modules\Review\App\Repositories;

use App\Support\ApiPagination;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Modules\BaseModule\App\Repositories\CustomBaseRepository;
use Modules\Order\App\Enums\OrderStatus;
use Modules\Order\App\Enums\OrderStatusCode;
use Modules\Review\App\Enums\ReviewStatus;
use Modules\Review\App\Models\Review;

/**
 * Every tenant/vendor/user scoping rule for reviews lives here, so adopting a
 * global tenant scope later is a change to this file rather than a hunt
 * through controllers (per the constitution's tenant-isolation guidance).
 */
class ReviewRepository extends CustomBaseRepository
{
    public function model(): string
    {
        return Review::class;
    }

    public function fileFields(): array
    {
        return [];
    }

    public function create(array $data): Review
    {
        return parent::createOne($data);
    }

    /**
     * `$id` is intentionally untyped — BaseRepository::update(array, $id)
     * declares it untyped and PHP forbids a child adding a type a concrete
     * parent left off.
     */
    /**
     * BaseRepository::updateOne() returns a bool (false when the write
     * failed), not the model — returning it straight through from a method
     * typed `: Review` raised
     * "Return value must be of type Review, false returned" and turned
     * every update into a 500. The row is re-read and returned; a failed
     * write raises instead of silently reporting success.
     */
    public function update(array $data, $id): Review
    {
        if (parent::updateOne($data, (int) $id) === false) {
            throw new \RuntimeException('Failed to update Review ['.$id.'].');
        }

        return Review::findOrFail((int) $id);
    }

    // ------------------------------------------------------------------
    // Verified-purchase lookup (REQ-071-001)
    // ------------------------------------------------------------------

    /**
     * The delivered order line backing a review, if one exists and belongs to
     * the given user + tenant + product. Verified-purchase is enforced
     * against the real `order_items → orders` (status = delivered) data —
     * never fabricated.
     *
     * Returns the matching `order_items` row (raw stdClass) or null. Reads
     * only `orders.status`/`orders.user_id` from Order, so there is no
     * coupling to the Order model's internal state beyond its schema and the
     * `OrderStatus::DELIVERED` enum value.
     */
    public function findDeliveredOrderItem(int $orderItemId, int $userId, int $tenantId, int $productId): ?object
    {
        return DB::table('order_items')
            ->join('orders', 'orders.id', '=', 'order_items.order_id')
            ->where('order_items.id', $orderItemId)
            ->where('order_items.tenant_id', $tenantId)
            ->where('order_items.product_id', $productId)
            ->where('orders.user_id', $userId)
            ->where('orders.tenant_id', $tenantId)
            ->where('orders.status', OrderStatusCode::DELIVERED->value)
            ->whereNotExists(function ($query): void {
                $query->selectRaw('1')->from('order_fulfillment_receipts')
                    ->whereColumn('order_fulfillment_receipts.order_id', 'orders.id')
                    ->whereColumn('order_fulfillment_receipts.tenant_id', 'orders.tenant_id')
                    ->where('order_fulfillment_receipts.target_status', OrderStatusCode::DELIVERED->value)
                    ->where('order_fulfillment_receipts.is_test', 1);
            })
            ->select('order_items.id', 'order_items.order_id', 'order_items.product_id')
            ->first();
    }

    // ------------------------------------------------------------------
    // Surface-scoped reads
    // ------------------------------------------------------------------

    public function listApprovedForProduct(int $tenantId, int $productId, array $filters = [], int $perPage = 15): LengthAwarePaginator
    {
        return Review::where('tenant_id', $tenantId)
            ->where('product_id', $productId)
            ->where('status', ReviewStatus::APPROVED)
            ->with(['images:id,review_id,path,sort_order,created_at,image_variants'])
            ->filter($filters)
            ->latest()
            ->paginate(ApiPagination::limit($perPage));
    }

    public function listForUser(int $userId, int $tenantId, array $filters = [], int $perPage = 15): LengthAwarePaginator
    {
        return Review::where('tenant_id', $tenantId)
            ->where('user_id', $userId)
            ->filter($filters)
            ->latest()
            ->paginate(ApiPagination::limit($perPage));
    }

    public function findForUser(int $userId, int $tenantId, int $reviewId): ?Review
    {
        return Review::where('id', $reviewId)
            ->where('tenant_id', $tenantId)
            ->where('user_id', $userId)
            ->first();
    }

    public function listForTenant(int $tenantId, array $filters = [], int $perPage = 15): LengthAwarePaginator
    {
        return Review::where('tenant_id', $tenantId)
            ->with(['product.translations', 'user:id,name'])
            ->filter($filters)
            ->latest()
            ->paginate(ApiPagination::limit($perPage));
    }

    public function findForTenant(int $tenantId, int $reviewId): ?Review
    {
        return Review::where('id', $reviewId)
            ->where('tenant_id', $tenantId)
            ->with(['product.translations', 'user:id,name'])
            ->first();
    }

    /**
     * Vendor ownership: reviews → products, matched on products.vendor_id.
     *
     * Expressed as a `whereIn(id, subquery)` rather than a flat join for the
     * same reason ReturnRequestRepository does: `reviews` and `products` both
     * carry `tenant_id`, so a real join makes that column ambiguous the
     * moment ReviewFilter's own `tenantId` filter is applied on top.
     */
    public function whereOwnedByVendor(int $vendorId, int $tenantId): Builder
    {
        return Review::where('tenant_id', $tenantId)
            ->whereIn('id', function ($query) use ($vendorId, $tenantId): void {
                $query->select('reviews.id')
                    ->from('reviews')
                    ->join('products', 'products.id', '=', 'reviews.product_id')
                    ->where('products.vendor_id', $vendorId)
                    ->where('reviews.tenant_id', $tenantId);
            });
    }

    public function listForVendor(int $vendorId, int $tenantId, array $filters = [], int $perPage = 15): LengthAwarePaginator
    {
        return $this->whereOwnedByVendor($vendorId, $tenantId)
            // The vendor's whole job on this screen is "replied / awaiting
            // reply", which needs `responses` loaded; `product` gives the row
            // a name instead of a bare product_id. Both are eager — one extra
            // query each for the page, never one per row.
            ->with(['responses', 'product:id,sku,slug', 'product.translations:product_id,locale,name,slug'])
            ->filter($filters)
            ->latest()
            ->paginate(ApiPagination::limit($perPage));
    }

    public function findForVendor(int $vendorId, int $tenantId, int $reviewId): ?Review
    {
        return $this->whereOwnedByVendor($vendorId, $tenantId)
            ->with(['responses', 'product:id,sku,slug', 'product.translations:product_id,locale,name,slug'])
            ->where('id', $reviewId)
            ->first();
    }

    public function listGlobal(array $filters = [], int $perPage = 15): LengthAwarePaginator
    {
        // Platform-admin surface only — deliberately unscoped by tenant.
        //
        // Display-only enrichment: the admin list previously shipped bare
        // product_id/user_id columns. `ReviewResource` reads the names behind
        // whenLoaded, so eager-load them here (product name is
        // Astrotomic-translatable — translations ride along; user is plain).
        return Review::filter($filters)
            ->with(['product.translations', 'user:id,name'])
            ->latest()
            ->paginate(ApiPagination::limit($perPage));
    }

    public function findGlobal(int $reviewId): ?Review
    {
        return Review::where('id', $reviewId)->first();
    }

    /**
     * Whether the given user has already reviewed this (tenant, product).
     * The `(tenant_id, product_id, user_id)` unique index is the backstop;
     * this is the friendly pre-check that turns a 500 into a 422.
     */
    public function existsForUserProduct(int $userId, int $tenantId, int $productId): bool
    {
        return Review::where('tenant_id', $tenantId)
            ->where('product_id', $productId)
            ->where('user_id', $userId)
            ->exists();
    }
}
