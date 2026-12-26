<?php

declare(strict_types=1);

namespace Modules\Review\App\Contracts;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Modules\Review\App\Enums\ReviewVoteType;
use Modules\Review\App\Exceptions\ReviewValidationException;
use Modules\Review\App\Models\ProductAnswer;
use Modules\Review\App\Models\ProductQuestion;
use Modules\Review\App\Models\Review;
use Modules\Review\App\Models\ReviewImage;
use Modules\Review\App\Models\ReviewResponse;
use Modules\User\App\Models\User;

interface ReviewServiceInterface
{
    /**
     * Submit a review (REQ-071-001). Verified-purchase is enforced: the
     * supplied `order_item_id` must reference a delivered line owned by the
     * user in the resolved tenant for the target product, or the call throws
     * a ValidationException-like domain exception. `is_verified_purchase` is
     * set to true on success — never fabricated.
     *
     * @param  array{order_item_id:int, rating:int, title?:string, body?:string}  $data
     *
     * @throws ReviewValidationException
     */
    public function submit(array $data, User $user, int $tenantId): Review;

    /** Edit-window update of the caller's own review (rating/title/body). */
    public function update(Review $review, array $data, ?User $actor = null): Review;

    /** Delete the caller's own review; summary is reconciled by the observer. */
    public function delete(Review $review, ?User $actor = null): void;

    /**
     * One helpful/not_helpful vote per (review, user); upserts, keeping
     * `reviews.helpful_count` reconcilable with `review_votes` (REQ-071-007).
     */
    public function vote(Review $review, User $user, ReviewVoteType $vote): Review;

    /**
     * Vendor dual-scoped reply (REQ-071-004): resolves `vendor_id` via
     * `reviews.product_id → products.vendor_id`, dual-scoped with the resolved
     * tenant + an `approved` tenant_vendors link; one reply per review.
     *
     * Pass `$asStore = true` for the tenant-admin "respond as store" path,
     * which skips the vendor-ownership check (the scoped read above already
     * gated the review to the tenant).
     *
     * @throws ReviewValidationException
     */
    public function respond(Review $review, string $body, object $replier, int $vendorId, int $tenantId, bool $asStore = false): ReviewResponse;

    /** Upload up to 5 images per review (REQ-071-006); a 6th is rejected. */
    public function uploadImage(Review $review, mixed $file, ?User $actor = null): ReviewImage;

    public function removeImage(Review $review, int $imageId, User $actor): void;

    /** Ask a product question (pending by default). */
    public function askQuestion(array $data, User $user, int $tenantId): ProductQuestion;

    /**
     * Answer a question; `is_official` is set from the responder's guard.
     * Vendor Admins may only answer questions on their own products.
     */
    public function answerQuestion(ProductQuestion $question, string $answer, object $responder, ?int $vendorId = null, ?int $tenantId = null): ProductAnswer;

    // ------------------------------------------------------------------
    // Surface-scoped reads — null (404) rather than 403 on a scope miss.
    // ------------------------------------------------------------------

    /** Approved reviews for a product (public storefront). */
    public function listApprovedForProduct(int $tenantId, int $productId, array $filters = [], int $perPage = 15): LengthAwarePaginator;

    public function storefrontProductExists(int $tenantId, int $productId): bool;

    public function listForUser(int $userId, int $tenantId, array $filters = [], int $perPage = 15): LengthAwarePaginator;

    public function eligibleItems(int $userId, int $tenantId, int $perPage = 15): LengthAwarePaginator;

    public function findApproved(int $tenantId, int $productId, int $reviewId): ?Review;

    public function findForUser(int $userId, int $tenantId, int $reviewId): ?Review;

    public function listForTenant(int $tenantId, array $filters = [], int $perPage = 15): LengthAwarePaginator;

    public function findForTenant(int $tenantId, int $reviewId): ?Review;

    public function listForVendor(int $vendorId, int $tenantId, array $filters = [], int $perPage = 15): LengthAwarePaginator;

    public function findForVendor(int $vendorId, int $tenantId, int $reviewId): ?Review;

    public function listGlobal(array $filters = [], int $perPage = 15): LengthAwarePaginator;

    public function findGlobalDetail(int $reviewId): ?Review;

    public function findTenantDetail(int $tenantId, int $reviewId): ?Review;

    public function findVendorDetail(int $vendorId, int $tenantId, int $reviewId): ?Review;

    public function findTenantQuestionDetail(int $tenantId, int $questionId): ?ProductQuestion;

    public function tenantReviewDecision(int $tenantId, Review $review): Review;

    public function tenantQuestionDecision(int $tenantId, ProductQuestion $question): ProductQuestion;

    public function findGlobal(int $reviewId): ?Review;

    /** Published questions + answers for a product (public storefront). */
    public function listPublishedQuestionsForProduct(int $tenantId, int $productId, int $perPage = 15): LengthAwarePaginator;

    public function listQuestionsForTenant(int $tenantId, array $filters = [], int $perPage = 15): LengthAwarePaginator;

    public function findQuestionForTenant(int $tenantId, int $questionId): ?ProductQuestion;

    /** Questions on a vendor's own products, within the active workspace. */
    public function listQuestionsForVendor(int $vendorId, int $tenantId, array $filters = [], int $perPage = 15): LengthAwarePaginator;

    public function findQuestionForVendor(int $vendorId, int $tenantId, int $questionId): ?ProductQuestion;

    /** The cached rating summary for a product (creates it lazily). */
    public function ratingSummary(int $tenantId, int $productId): array;
}
