<?php

declare(strict_types=1);

namespace Modules\Review\App\Repositories;

use App\Support\ApiPagination;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Modules\BaseModule\App\Repositories\CustomBaseRepository;
use Modules\Order\App\Enums\OrderStatus;
use Modules\Product\App\Models\Product;
use Modules\Review\App\Contracts\ReviewRepositoryInterface;
use Modules\Review\App\Enums\ReviewMediaStatus;
use Modules\Review\App\Enums\ReviewModerationAction;
use Modules\Review\App\Enums\ReviewStatus;
use Modules\Review\App\Enums\ReviewVoteType;
use Modules\Review\App\Filters\ReviewTextFilter;
use Modules\Review\App\Models\Review;
use Modules\Review\App\Models\ReviewImage;
use Modules\Review\App\Support\ReviewPurchaseEligibility;
use Modules\Tenant\App\Models\Tenant;
use Modules\Tenant\App\Models\TenantSetting;

/**
 * Every tenant/vendor/user scoping rule for reviews lives here, so adopting a
 * global tenant scope later is a change to this file rather than a hunt
 * through controllers (per the constitution's tenant-isolation guidance).
 */
class ReviewRepository extends CustomBaseRepository implements ReviewRepositoryInterface
{
    public function model(): string
    {
        return Review::class;
    }

    public function lockReview(Review $review): Review
    {
        return Review::query()->where('tenant_id', $review->tenant_id)->whereKey($review->id)->lockForUpdate()->firstOrFail();
    }

    public function recordModeration(
        Review $review,
        ReviewModerationAction $action,
        ?ReviewStatus $previousStatus,
        ?ReviewStatus $status,
        ?Model $actor,
        ?string $reason = null,
    ): void {
        $event = $review->moderationHistory()->create([
            'tenant_id' => $review->tenant_id,
            'revision' => $review->revision,
            'action' => $action,
            'previous_status' => $previousStatus,
            'status' => $status,
            'actor_type' => $actor?->getMorphClass(),
            'actor_id' => $actor?->getKey(),
            'reason' => $reason,
        ]);
        if (! $event->exists) {
            throw new \RuntimeException('ReviewModerationEvent was not persisted.');
        }
    }

    public function autoApprove(int $tenantId): bool
    {
        return (bool) TenantSetting::query()
            ->where('tenant_id', $tenantId)->value('review_auto_approve');
    }

    public function updateAutoApprove(int $tenantId, bool $autoApprove): void
    {
        $this->persistSettings($tenantId, ['review_auto_approve' => (int) $autoApprove]);
    }

    public function inboxInvitationsEnabled(int $tenantId): bool
    {
        return (bool) TenantSetting::query()->where('tenant_id', $tenantId)->value('review_inbox_invitations');
    }

    public function updateInboxInvitations(int $tenantId, bool $enabled): TenantSetting
    {
        return $this->persistSettings($tenantId, ['review_inbox_invitations' => (int) $enabled]);
    }

    public function fileFields(): array
    {
        return [];
    }

    public function create(array $data): Review
    {
        $review = Review::query()->create($data);
        if (! $review->exists) {
            throw new \RuntimeException('Review creation was rejected.');
        }

        return $review;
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
        return $this->purchasedLines($tenantId, $userId)
            ->where('order_items.id', $orderItemId)
            ->where('order_items.product_id', $productId)
            ->select('order_items.id', 'order_items.order_id', 'order_items.product_id')
            ->lockForUpdate()
            ->first();
    }

    public function eligibleItems(int $tenantId, int $userId, int $perPage): LengthAwarePaginator
    {
        $onePerProduct = $this->purchasedLines($tenantId, $userId)
            ->whereIn('order_items.product_id', Product::query()->where('products.tenant_id', $tenantId)->published()->select('products.id'))
            ->whereNotExists(fn ($review) => $review->selectRaw('1')->from('reviews')
                ->where('reviews.tenant_id', $tenantId)->where('reviews.user_id', $userId)
                ->whereColumn('reviews.product_id', 'order_items.product_id'))
            ->groupBy('order_items.product_id')->selectRaw('MAX(order_items.id) AS id');

        return DB::table('order_items')->joinSub($onePerProduct, 'eligible', 'eligible.id', '=', 'order_items.id')
            ->where('order_items.tenant_id', $tenantId)
            ->select('order_items.id', 'order_items.product_id', 'order_items.product_name')
            ->orderByDesc('order_items.id')->paginate(ApiPagination::limit($perPage));
    }

    private function purchasedLines(int $tenantId, int $userId): \Illuminate\Database\Query\Builder
    {
        $lines = DB::table('order_items')
            ->join('orders', 'orders.id', '=', 'order_items.order_id')
            ->where('order_items.tenant_id', $tenantId)
            ->where('orders.user_id', $userId)
            ->where('orders.tenant_id', $tenantId);

        return ReviewPurchaseEligibility::apply($lines);
    }

    // ------------------------------------------------------------------
    // Surface-scoped reads
    // ------------------------------------------------------------------

    public function storefrontProductExists(int $tenantId, int $productId): bool
    {
        return Product::query()->where('products.tenant_id', $tenantId)
            ->whereKey($productId)->published()->exists();
    }

    public function listApprovedForProduct(int $tenantId, int $productId, array $filters = [], int $perPage = 15): LengthAwarePaginator
    {
        return Review::where('tenant_id', $tenantId)
            ->where('product_id', $productId)
            ->where('status', ReviewStatus::APPROVED)
            ->with([
                'images' => fn ($query) => $query->publishable()
                    ->select('id', 'review_id', 'path', 'sort_order', 'created_at', 'image_variants', 'media_status'),
                'responses' => fn ($query) => $query->where('tenant_id', $tenantId)->oldest('id')->limit(20)
                    ->select('id', 'review_id', 'replier_type', 'body', 'created_at'),
            ])
            ->filter(Arr::only($filters, [
                'search', 'rating', 'maximumRating', 'maximum_rating', 'hasPhotos', 'has_photos',
                'isVerifiedPurchase', 'is_verified_purchase',
            ]), ReviewTextFilter::class)
            ->latest()
            ->paginate(ApiPagination::limit($perPage));
    }

    public function listForUser(int $userId, int $tenantId, array $filters = [], int $perPage = 15): LengthAwarePaginator
    {
        return Review::where('tenant_id', $tenantId)
            ->where('user_id', $userId)
            ->with(['images', 'product.translations'])
            ->filter($filters)
            ->latest()
            ->paginate(ApiPagination::limit($perPage));
    }

    public function findApproved(int $tenantId, int $productId, int $reviewId): ?Review
    {
        return Review::query()->where('tenant_id', $tenantId)->where('product_id', $productId)
            ->where('status', ReviewStatus::APPROVED)->find($reviewId);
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
                    ->where('products.tenant_id', $tenantId)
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
            ->filter(Arr::only($filters, [
                'search', 'status', 'rating', 'isVerifiedPurchase', 'is_verified_purchase', 'productId',
                'hasResponse', 'has_response', 'dateRange', 'date_range',
            ]), ReviewTextFilter::class)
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

    public function loadModerationDetail(Review $review): Review
    {
        // The relation orders revisions newest first. Always constrain the history
        // to the review's own tenant, including on the global admin surface.
        return $review->loadMissing(['product.translations', 'user'])->load([
            'images',
            'responses',
            'moderationHistory' => fn ($events) => $events->where('tenant_id', $review->tenant_id)->limit(50),
        ]);
    }

    public function loadVendorDetail(Review $review): Review
    {
        return $review->loadMissing(['images', 'responses']);
    }

    public function loadDecisionReferences(Review $review): Review
    {
        return $review->loadMissing(['product.translations', 'user:id,name']);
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

    public function lockReviews(int ...$ids): Collection
    {
        // Both identities were proved and locked by the platform account service.
        // Tenant and product remain part of each review's identity during reconciliation.
        return Review::query()->with('images:id,review_id,path')->whereIn('user_id', $ids)->orderBy('id')->lockForUpdate()->get();
    }

    public function transferReview(Review $review, int $survivorId): void
    {
        if (! $review->forceFill(['user_id' => $survivorId, 'revision' => $review->revision + 1])->save()) {
            throw new \RuntimeException('Review transfer was rejected.');
        }
    }

    public function withdraw(Review $review): void
    {
        if (! $review->delete()) {
            throw new \RuntimeException('Review withdrawal was rejected.');
        }
    }

    public function disposeQuestions(int $customerId, ?int $survivorId = null): void
    {
        $questions = DB::table('product_questions')->where('user_id', $customerId);
        if ($survivorId === null) {
            $questions->delete();

            return;
        }

        $questions->update(['user_id' => $survivorId]);
    }

    public function removeVotesBy(int $customerId, ?int $reviewId = null): void
    {
        $votes = DB::table('review_votes')->where('user_id', $customerId);
        if ($reviewId !== null) {
            $votes->where('review_id', $reviewId);
        }
        $reviews = Review::query()->whereIn('id', (clone $votes)->select('review_id'))
            ->orderBy('id')->lockForUpdate()->get();
        if ($reviews->isEmpty()) {
            return;
        }

        $ids = $reviews->modelKeys();
        $votes->whereIntegerInRaw('review_id', $ids)->delete();
        $counts = DB::table('review_votes')->whereIntegerInRaw('review_id', $ids)
            ->where('vote', ReviewVoteType::HELPFUL->value)->groupBy('review_id')
            ->selectRaw('review_id, count(*) as helpful')->pluck('helpful', 'review_id');
        foreach ($reviews as $review) {
            if (! $review->forceFill(['helpful_count' => (int) ($counts[$review->id] ?? 0)])->save()) {
                throw new \RuntimeException('Review vote count was not persisted.');
            }
        }
    }

    public function lockSettingsTenant(int $tenantId): void
    {
        Tenant::withoutActiveScope()->whereKey($tenantId)->lockForUpdate()->firstOrFail();
    }

    private function persistSettings(int $tenantId, array $flags): TenantSetting
    {
        $settings = TenantSetting::query()->firstOrCreate(['tenant_id' => $tenantId], $flags);
        if (! $settings->exists || (! $settings->wasRecentlyCreated && ! $settings->update($flags))) {
            throw new \RuntimeException('Review settings were not persisted.');
        }

        return $settings;
    }

    public function currentReview(Review $review): Review
    {
        return Review::query()->where('tenant_id', $review->tenant_id)->whereKey($review->id)->firstOrFail();
    }

    public function advanceRevision(Review $review, ReviewStatus $status): void
    {
        $review->forceFill(['status' => $status, 'revision' => $review->revision + 1]);
        if (! $review->save()) {
            throw new \RuntimeException('Review revision was not persisted.');
        }
    }

    public function hasProcessingMedia(Review $review): bool
    {
        return $review->images()->where('media_status', ReviewMediaStatus::Processing->value)->exists();
    }

    public function approveReadyMedia(Review $review): void
    {
        $review->images()->where('media_status', ReviewMediaStatus::Ready->value)
            ->update(['media_status' => ReviewMediaStatus::Approved->value]);
    }

    public function imagePaths(Review $review): array
    {
        return $review->images()->pluck('path')->all();
    }

    public function imageCount(Review $review): int
    {
        return $review->images()->where(fn ($images) => $images
            ->whereNull('media_status')->orWhere('media_status', '!=', ReviewMediaStatus::Failed->value))->count();
    }

    public function addProcessingImage(Review $review, string $path): ReviewImage
    {
        $image = $review->images()->create([
            'path' => $path,
            'sort_order' => (int) ($review->images()->max('sort_order') ?? -1) + 1,
            'media_status' => ReviewMediaStatus::Processing,
        ]);
        if (! $image->exists) {
            throw new \RuntimeException('ReviewImage was not persisted.');
        }

        return $image;
    }

    public function removeImage(Review $review, int $imageId): string
    {
        $image = $review->images()->whereKey($imageId)->lockForUpdate()->firstOrFail();
        if (! $image->delete()) {
            throw new \RuntimeException('ReviewImage deletion was rejected.');
        }

        return $image->path;
    }

    /** The parent review is locked for the vote and the matching count change. */
    public function recordVote(Review $review, int $userId, ReviewVoteType $vote): void
    {
        $row = $review->votes()->firstOrNew(['user_id' => $userId]);
        if ($row->vote === $vote) {
            return;
        }

        $delta = (int) ($vote === ReviewVoteType::HELPFUL) - (int) ($row->vote === ReviewVoteType::HELPFUL);
        if (! $row->fill(['vote' => $vote->value])->save()) {
            throw new \RuntimeException('ReviewVote was not persisted.');
        }
        if ($delta !== 0 && ! $review->increment('helpful_count', $delta)) {
            throw new \RuntimeException('Review helpful count was not persisted.');
        }
    }
}
