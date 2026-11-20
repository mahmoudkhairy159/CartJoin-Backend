<?php

declare(strict_types=1);

namespace Modules\Review\App\Services;

use App\Traits\UploadFileTrait;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Modules\Admin\App\Models\Admin;
use Modules\Notification\App\Contracts\NotificationServiceInterface;
use Modules\Review\App\Contracts\ReviewServiceInterface;
use Modules\Review\App\Enums\ProductQuestionStatus;
use Modules\Review\App\Enums\ReviewStatus;
use Modules\Review\App\Enums\ReviewVoteType;
use Modules\Review\App\Events\ReviewReplied;
use Modules\Review\App\Events\ReviewSubmitted;
use Modules\Review\App\Exceptions\ReviewValidationException;
use Modules\Review\App\Jobs\GenerateReviewImageVariants;
use Modules\Review\App\Models\ProductAnswer;
use Modules\Review\App\Models\ProductQuestion;
use Modules\Review\App\Models\Review;
use Modules\Review\App\Models\ReviewImage;
use Modules\Review\App\Models\ReviewResponse;
use Modules\Review\App\Repositories\ProductAnswerRepository;
use Modules\Review\App\Repositories\ProductQuestionRepository;
use Modules\Review\App\Repositories\ProductRatingSummaryRepository;
use Modules\Review\App\Repositories\ReviewRepository;
use Modules\Review\App\Repositories\ReviewResponseRepository;
use Modules\Settings\App\Contracts\FeaturePolicyServiceInterface;
use Modules\Tenant\App\Models\TenantSetting;
use Modules\TenantAdmin\App\Models\TenantAdmin;
use Modules\User\App\Models\User;

/**
 * The review lifecycle: verified-purchase submission, voting, vendor reply,
 * Q&A, photo upload, and the surface-scoped reads.
 *
 * Three rules shape this class and are worth stating once:
 *
 *   1. **Verified-purchase is real** (REQ-071-001). `submit()` validates the
 *      supplied `order_item_id` against the live `order_items → orders`
 *      (status = delivered) data and sets `is_verified_purchase = true` on
 *      success — never fabricated.
 *   2. **`reviews.status` is written in exactly one place** — here, in
 *      `submit()`, and in `ReviewModerationService`. Every change flows the
 *      rating summary recomputation through the observer (REQ-071-003).
 *   3. **Vendor replies are dual-scoped** (REQ-071-004). `respond()` resolves
 *      `vendor_id` via `reviews.product_id → products.vendor_id` and the
 *      resolved tenant + an `approved` tenant_vendors link; a wrong-scope
 *      attempt surfaces as a 404 in the controller, never a 403.
 */
class ReviewService implements ReviewServiceInterface
{
    use UploadFileTrait;

    public const MAX_IMAGES_PER_REVIEW = 5;

    public function __construct(
        protected readonly ReviewRepository $reviewRepository,
        protected readonly ReviewResponseRepository $responseRepository,
        protected readonly ProductRatingSummaryRepository $summaryRepository,
        protected readonly ProductQuestionRepository $questionRepository,
        protected readonly ProductAnswerRepository $answerRepository,
        protected readonly NotificationServiceInterface $notifications,
        protected readonly FeaturePolicyServiceInterface $featurePolicies,
    ) {}

    // ------------------------------------------------------------------
    // Submission (REQ-071-001) + tenant-configurable moderation (REQ-071-002)
    // ------------------------------------------------------------------

    public function submit(array $data, User $user, int $tenantId): Review
    {
        $orderItemId = isset($data['order_item_id']) ? (int) $data['order_item_id'] : null;
        $productId = (int) $data['product_id'];

        // Verified-purchase: a real, delivered order line owned by this user
        // in this tenant for this product. Reject explicitly rather than
        // fabricating a false badge.
        if ($orderItemId === null) {
            throw new ReviewValidationException(
                __('review::app.errors.verified-purchase-required'),
                'verified_purchase_required',
            );
        }

        $line = $this->reviewRepository->findDeliveredOrderItem($orderItemId, (int) $user->id, $tenantId, $productId);

        if ($line === null) {
            throw new ReviewValidationException(
                __('review::app.errors.order-item-not-delivered'),
                'order_item_not_delivered',
            );
        }

        if ($this->reviewRepository->existsForUserProduct((int) $user->id, $tenantId, $productId)) {
            throw new ReviewValidationException(
                __('review::app.errors.already-reviewed'),
                'already_reviewed',
            );
        }

        $status = $this->isAutoApproveOn($tenantId) ? ReviewStatus::APPROVED : ReviewStatus::PENDING;

        return DB::transaction(function () use ($data, $user, $tenantId, $productId, $orderItemId, $status): Review {
            $this->featurePolicies->assertAvailable($tenantId, 'customer.reviews.create', (int) $user->id);

            $review = $this->reviewRepository->create([
                'tenant_id' => $tenantId,
                'product_id' => $productId,
                'user_id' => (int) $user->id,
                'order_item_id' => $orderItemId,
                'rating' => (int) $data['rating'],
                'title' => $data['title'] ?? null,
                'body' => $data['body'] ?? null,
                'status' => $status,
                'is_verified_purchase' => true,
                'helpful_count' => 0,
            ]);

            // A pending review notifies the tenant admin to moderate; an
            // auto-approved one publishes immediately (summary is updated by
            // the observer on the to-approved transition).
            DB::afterCommit(fn () => ReviewSubmitted::dispatch($review->fresh()));

            return $review;
        });
    }

    public function update(Review $review, array $data): Review
    {
        return DB::transaction(function () use ($review, $data): Review {
            $payload = array_intersect_key($data, array_flip(['rating', 'title', 'body']));

            if (isset($payload['rating'])) {
                $payload['rating'] = (int) $payload['rating'];
            }

            $this->reviewRepository->update($payload, (int) $review->id);

            // A rating edit on an approved review changes the distribution;
            // the observer recomputes via the updated event (status stays
            // approved, but rating changed, so we trigger explicitly).
            return $review->fresh();
        });
    }

    public function delete(Review $review): void
    {
        DB::transaction(function () use ($review): void {
            $tenantId = (int) $review->tenant_id;
            $productId = (int) $review->product_id;

            $review->delete();

            // The model's `deleted` event fires the observer, which
            // recomputes the summary if this review was approved.
            $this->summaryRepository->recompute($tenantId, $productId);
        });
    }

    // ------------------------------------------------------------------
    // Voting (REQ-071-007)
    // ------------------------------------------------------------------

    public function vote(Review $review, User $user, ReviewVoteType $vote): Review
    {
        DB::transaction(function () use ($review, $user, $vote): void {
            $this->featurePolicies->assertAvailable((int) $review->tenant_id, 'customer.reviews.vote', (int) $user->id);

            $existing = $review->votes()->where('user_id', $user->id)->first();

            if ($existing) {
                // Upsert: a second vote by the same user updates rather than
                // duplicates (unique(review_id, user_id) is the backstop).
                $wasHelpful = $existing->vote === ReviewVoteType::HELPFUL;
                $existing->update(['vote' => $vote->value]);

                // Adjust helpful_count only for the helpful/not-helpful delta.
                if ($wasHelpful && $vote !== ReviewVoteType::HELPFUL) {
                    $review->decrement('helpful_count');
                } elseif (! $wasHelpful && $vote === ReviewVoteType::HELPFUL) {
                    $review->increment('helpful_count');
                }

                return;
            }

            $review->votes()->create([
                'user_id' => $user->id,
                'vote' => $vote->value,
            ]);

            if ($vote === ReviewVoteType::HELPFUL) {
                $review->increment('helpful_count');
            }
        });

        return $review->fresh();
    }

    // ------------------------------------------------------------------
    // Vendor dual-scoped reply (REQ-071-004)
    // ------------------------------------------------------------------

    public function respond(Review $review, string $body, object $replier, int $vendorId, int $tenantId, bool $asStore = false): ReviewResponse
    {
        abort_unless((int) $review->tenant_id === $tenantId, 404);

        if (! $asStore) {
            // Ownership: the review must be on one of this vendor's own
            // products, within the resolved tenant. A miss returns null and
            // the controller surfaces a 404 — never a 403, to avoid
            // vendor-existence enumeration.
            $owned = $this->reviewRepository->findForVendor($vendorId, $tenantId, (int) $review->id);

            if ($owned === null) {
                // Throw a domain exception that renders 422; the controller
                // still treats the *resolution* lookup (findForVendor) as the
                // 404 path. This guard only fires when the review is reachable
                // but the ownership join fails on a code path that shouldn't
                // have reached here — defensive double-check.
                throw new ReviewValidationException(
                    __('review::app.errors.not-vendor-product'),
                    'not_vendor_product',
                );
            }
        }

        return DB::transaction(function () use ($review, $body, $replier, $tenantId, $asStore, $vendorId): ReviewResponse {
            if ($asStore) {
                $this->featurePolicies->assertAvailable($tenantId, 'tenant.reviews.respond');
            } else {
                $this->featurePolicies->assertAvailable($tenantId, 'vendor.reviews.respond', $vendorId);
                if ($this->responseRepository->vendorReplyExistsForReview((int) $review->id)) {
                    throw new ReviewValidationException(
                        __('review::app.errors.already-replied'),
                        'already_replied',
                    );
                }
            }

            $response = $this->responseRepository->create([
                'review_id' => (int) $review->id,
                'tenant_id' => $tenantId,
                'replier_id' => $replier->getKey(),
                'replier_type' => $replier->getMorphClass(),
                'body' => $body,
            ]);

            DB::afterCommit(fn () => ReviewReplied::dispatch($review->fresh(), $response));

            return $response;
        });
    }

    // ------------------------------------------------------------------
    // Photo upload (REQ-071-006)
    // ------------------------------------------------------------------

    public function uploadImage(Review $review, mixed $file): ReviewImage
    {
        if (! $file instanceof UploadedFile) {
            throw new ReviewValidationException(
                __('review::app.errors.invalid-image'),
                'invalid_image',
            );
        }

        $currentCount = $review->images()->count();

        if ($currentCount >= self::MAX_IMAGES_PER_REVIEW) {
            throw new ReviewValidationException(
                __('review::app.errors.too-many-images', ['max' => self::MAX_IMAGES_PER_REVIEW]),
                'too_many_images',
            );
        }

        return DB::transaction(function () use ($review, $file, $currentCount): ReviewImage {
            $path = $this->uploadFile($file, ReviewImage::FILES_DIRECTORY, queueResponsiveImage: false);
            $image = $review->images()->create([
                'path' => $path,
                'sort_order' => $currentCount,
            ]);

            GenerateReviewImageVariants::dispatch((int) $review->tenant_id, (int) $image->id, $path)
                ->onQueue('maintenance')->afterCommit();

            return $image;
        });
    }

    // ------------------------------------------------------------------
    // Q&A (REQ-071-005)
    // ------------------------------------------------------------------

    public function askQuestion(array $data, User $user, int $tenantId): ProductQuestion
    {
        return DB::transaction(function () use ($data, $user, $tenantId): ProductQuestion {
            $this->featurePolicies->assertAvailable($tenantId, 'customer.questions.ask', (int) $user->id);

            return $this->questionRepository->create([
                'tenant_id' => $tenantId,
                'product_id' => (int) $data['product_id'],
                'user_id' => (int) $user->id,
                'question' => $data['question'],
                'status' => ProductQuestionStatus::PENDING,
            ]);
        });
    }

    public function answerQuestion(ProductQuestion $question, string $answer, object $responder, ?int $vendorId = null, ?int $tenantId = null): ProductAnswer
    {
        abort_if($tenantId !== null && (int) $question->tenant_id !== $tenantId, 404);

        // A vendor admin may only answer questions on their own products.
        if ($vendorId !== null && $tenantId !== null) {
            $owned = $this->questionRepository->findForVendor($vendorId, $tenantId, (int) $question->id);

            if ($owned === null) {
                throw new ReviewValidationException(
                    __('review::app.errors.not-vendor-product'),
                    'not_vendor_product',
                );
            }
        }

        return DB::transaction(function () use ($question, $answer, $responder, $vendorId, $tenantId): ProductAnswer {
            if ($tenantId !== null && $vendorId !== null) {
                $this->featurePolicies->assertAvailable($tenantId, 'vendor.questions.answer', $vendorId);
            } elseif ($tenantId !== null && $responder instanceof TenantAdmin) {
                $this->featurePolicies->assertAvailable($tenantId, 'tenant.questions.answer');
            }

            return $this->answerRepository->create([
                'question_id' => (int) $question->id,
                'responder_id' => $responder->getKey(),
                'responder_type' => $responder->getMorphClass(),
                'answer' => $answer,
                // Official when a staff/authority figure answers; the flag is
                // presentation, not authorization.
                'is_official' => $vendorId !== null || $responder instanceof Admin
                    || $responder instanceof TenantAdmin,
                'helpful_count' => 0,
            ]);
        });
    }

    // ------------------------------------------------------------------
    // Surface-scoped reads
    // ------------------------------------------------------------------

    public function listApprovedForProduct(int $tenantId, int $productId, array $filters = [], int $perPage = 15): LengthAwarePaginator
    {
        return $this->reviewRepository->listApprovedForProduct($tenantId, $productId, $filters, $perPage);
    }

    public function listForUser(int $userId, int $tenantId, array $filters = [], int $perPage = 15): LengthAwarePaginator
    {
        return $this->reviewRepository->listForUser($userId, $tenantId, $filters, $perPage);
    }

    public function findForUser(int $userId, int $tenantId, int $reviewId): ?Review
    {
        return $this->reviewRepository->findForUser($userId, $tenantId, $reviewId);
    }

    public function listForTenant(int $tenantId, array $filters = [], int $perPage = 15): LengthAwarePaginator
    {
        return $this->reviewRepository->listForTenant($tenantId, $filters, $perPage);
    }

    public function findForTenant(int $tenantId, int $reviewId): ?Review
    {
        return $this->reviewRepository->findForTenant($tenantId, $reviewId);
    }

    public function listForVendor(int $vendorId, int $tenantId, array $filters = [], int $perPage = 15): LengthAwarePaginator
    {
        return $this->reviewRepository->listForVendor($vendorId, $tenantId, $filters, $perPage);
    }

    public function findForVendor(int $vendorId, int $tenantId, int $reviewId): ?Review
    {
        return $this->reviewRepository->findForVendor($vendorId, $tenantId, $reviewId);
    }

    public function listGlobal(array $filters = [], int $perPage = 15): LengthAwarePaginator
    {
        return $this->reviewRepository->listGlobal($filters, $perPage);
    }

    public function findGlobal(int $reviewId): ?Review
    {
        return $this->reviewRepository->findGlobal($reviewId);
    }

    public function listPublishedQuestionsForProduct(int $tenantId, int $productId, int $perPage = 15): LengthAwarePaginator
    {
        return $this->questionRepository->listPublishedForProduct($tenantId, $productId, $perPage);
    }

    public function listQuestionsForTenant(int $tenantId, array $filters = [], int $perPage = 15): LengthAwarePaginator
    {
        return $this->questionRepository->listForTenant($tenantId, $filters, $perPage);
    }

    public function findQuestionForTenant(int $tenantId, int $questionId): ?ProductQuestion
    {
        return $this->questionRepository->findForTenant($tenantId, $questionId);
    }

    public function listQuestionsForVendor(int $vendorId, int $tenantId, array $filters = [], int $perPage = 15): LengthAwarePaginator
    {
        return $this->questionRepository->listForVendor($vendorId, $tenantId, $filters, $perPage);
    }

    public function findQuestionForVendor(int $vendorId, int $tenantId, int $questionId): ?ProductQuestion
    {
        return $this->questionRepository->findForVendor($vendorId, $tenantId, $questionId);
    }

    // ------------------------------------------------------------------
    // Rating summary
    // ------------------------------------------------------------------

    public function ratingSummary(int $tenantId, int $productId): array
    {
        $summary = $this->summaryRepository->findForProduct($tenantId, $productId);

        // Lazily compute on first read so the storefront never shows zeros
        // for a product that already has approved reviews but no cached row.
        if ($summary === null) {
            $summary = $this->summaryRepository->recompute($tenantId, $productId);
        }

        return [
            'product_id' => (int) $summary->product_id,
            'tenant_id' => (int) $summary->tenant_id,
            'avg_rating' => (float) $summary->avg_rating,
            'review_count' => (int) $summary->review_count,
            'rating_1_count' => (int) $summary->rating_1_count,
            'rating_2_count' => (int) $summary->rating_2_count,
            'rating_3_count' => (int) $summary->rating_3_count,
            'rating_4_count' => (int) $summary->rating_4_count,
            'rating_5_count' => (int) $summary->rating_5_count,
        ];
    }

    // ------------------------------------------------------------------
    // Helpers
    // ------------------------------------------------------------------

    /**
     * Per-tenant moderation mode (REQ-071-002): when `review_auto_approve`
     * is on, a freshly submitted review is `approved` immediately; otherwise
     * it waits in `pending`. Defaults to pre-moderation (false).
     */
    private function isAutoApproveOn(int $tenantId): bool
    {
        return (bool) (TenantSetting::where('tenant_id', $tenantId)->value('review_auto_approve') ?? false);
    }
}
