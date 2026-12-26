<?php

declare(strict_types=1);

namespace Modules\Review\App\Services;

use App\Traits\UploadFileTrait;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Modules\Admin\App\Models\Admin;
use Modules\Notification\App\Contracts\NotificationServiceInterface;
use Modules\Review\App\Contracts\ProductAnswerRepositoryInterface;
use Modules\Review\App\Contracts\ProductQuestionRepositoryInterface;
use Modules\Review\App\Contracts\ProductRatingSummaryRepositoryInterface;
use Modules\Review\App\Contracts\ReviewRepositoryInterface;
use Modules\Review\App\Contracts\ReviewResponseRepositoryInterface;
use Modules\Review\App\Contracts\ReviewServiceInterface;
use Modules\Review\App\Enums\ProductQuestionStatus;
use Modules\Review\App\Enums\ReviewMediaStatus;
use Modules\Review\App\Enums\ReviewModerationAction;
use Modules\Review\App\Enums\ReviewStatus;
use Modules\Review\App\Enums\ReviewVoteType;
use Modules\Review\App\Events\ReviewReplied;
use Modules\Review\App\Events\ReviewSubmitted;
use Modules\Review\App\Exceptions\ReviewConflictException;
use Modules\Review\App\Exceptions\ReviewValidationException;
use Modules\Review\App\Jobs\GenerateReviewImageVariants;
use Modules\Review\App\Jobs\PurgeReviewImage;
use Modules\Review\App\Models\ProductAnswer;
use Modules\Review\App\Models\ProductQuestion;
use Modules\Review\App\Models\Review;
use Modules\Review\App\Models\ReviewImage;
use Modules\Review\App\Models\ReviewResponse;
use Modules\Settings\App\Contracts\FeaturePolicyServiceInterface;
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
        protected readonly ReviewRepositoryInterface $reviewRepository,
        protected readonly ReviewResponseRepositoryInterface $responseRepository,
        protected readonly ProductRatingSummaryRepositoryInterface $summaryRepository,
        protected readonly ProductQuestionRepositoryInterface $questionRepository,
        protected readonly ProductAnswerRepositoryInterface $answerRepository,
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

        try {
            return DB::transaction(function () use ($data, $user, $tenantId, $productId, $orderItemId): Review {
                return $this->submitFromPurchase($data, $user, $tenantId, $productId, $orderItemId);
            }, 3);
        } catch (UniqueConstraintViolationException $error) {
            if (! $this->reviewRepository->existsForUserProduct((int) $user->id, $tenantId, $productId)) {
                throw $error;
            }
            throw new ReviewValidationException(__('review::app.errors.already-reviewed'), 'already_reviewed');
        }
    }

    private function submitFromPurchase(array $data, User $user, int $tenantId, int $productId, int $orderItemId): Review
    {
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

        $status = $this->reviewRepository->autoApprove($tenantId) ? ReviewStatus::APPROVED : ReviewStatus::PENDING;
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
        DB::afterCommit(fn () => ReviewSubmitted::dispatch($review->fresh()));

        return $review;
    }

    public function update(Review $review, array $data, ?User $actor = null): Review
    {
        return DB::transaction(function () use ($review, $data, $actor): Review {
            $locked = $this->reviewRepository->lockReview($review);
            $this->requireEditable($locked);
            $this->featurePolicies->assertAvailable((int) $locked->tenant_id, 'customer.reviews.create', (int) $locked->user_id);
            if (isset($data['expected_revision']) && (int) $data['expected_revision'] !== $locked->revision) {
                throw new ReviewConflictException('stale_revision');
            }
            $payload = array_intersect_key($data, array_flip(['rating', 'title', 'body']));
            if (isset($payload['rating'])) {
                $payload['rating'] = (int) $payload['rating'];
            }

            $locked->fill($payload);
            if ($locked->isDirty()) {
                $this->queueRevision($locked, ReviewModerationAction::AuthorEdit, $actor);
            }

            return $locked;
        }, 3);
    }

    public function delete(Review $review, ?User $actor = null): void
    {
        DB::transaction(function () use ($review, $actor): void {
            $locked = $this->reviewRepository->lockReview($review);
            $this->requireEditable($locked);
            $paths = $locked->images()->pluck('path');
            $locked->revision++;
            $this->reviewRepository->recordModeration($locked, ReviewModerationAction::AuthorDelete, $locked->status, null, $actor);
            $locked->delete();

            foreach ($paths as $path) {
                PurgeReviewImage::dispatch($path)->onQueue('maintenance')->afterCommit();
            }
        }, 3);
    }

    private function requireEditable(Review $review): void
    {
        if ($review->status === ReviewStatus::HIDDEN) {
            throw new ReviewConflictException('platform_hold');
        }
    }

    private function queueRevision(Review $review, ReviewModerationAction $action, ?User $actor): void
    {
        $from = $review->status;
        $review->forceFill(['revision' => $review->revision + 1, 'status' => ReviewStatus::PENDING])->save();
        $this->reviewRepository->recordModeration($review, $action, $from, ReviewStatus::PENDING, $actor);
        if ($from !== ReviewStatus::PENDING) {
            DB::afterCommit(fn () => ReviewSubmitted::dispatch(clone $review));
        }
    }

    // ------------------------------------------------------------------
    // Voting (REQ-071-007)
    // ------------------------------------------------------------------

    public function vote(Review $review, User $user, ReviewVoteType $vote): Review
    {
        DB::transaction(function () use ($review, $user, $vote): void {
            $review = $this->reviewRepository->lockReview($review);
            abort_unless($review->status === ReviewStatus::APPROVED, 404);
            abort_if((int) $review->user_id === (int) $user->id, 403);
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
            $review = $this->reviewRepository->lockReview($review);
            if ($review->status !== ReviewStatus::APPROVED) {
                throw new ReviewConflictException('invalid_transition');
            }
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

    public function uploadImage(Review $review, mixed $file, ?User $actor = null): ReviewImage
    {
        if (! $file instanceof UploadedFile) {
            throw new ReviewValidationException(__('review::app.errors.invalid-image'), 'invalid_image');
        }

        return DB::transaction(function () use ($review, $file, $actor): ReviewImage {
            $locked = $this->reviewRepository->lockReview($review);
            $this->requireEditable($locked);
            $this->featurePolicies->assertAvailable((int) $locked->tenant_id, 'customer.reviews.create', (int) $locked->user_id);
            $count = $locked->images()->where(fn ($images) => $images
                ->whereNull('media_status')->orWhere('media_status', '!=', ReviewMediaStatus::Failed->value))->count();
            if ($count >= self::MAX_IMAGES_PER_REVIEW) {
                throw new ReviewValidationException(
                    __('review::app.errors.too-many-images', ['max' => self::MAX_IMAGES_PER_REVIEW]),
                    'too_many_images',
                );
            }

            $directory = ReviewImage::FILES_DIRECTORY.'/'.$locked->tenant_id.'/'.$locked->id;
            $path = Storage::disk('s3')->putFileAs($directory, $file, $file->hashName(), ['visibility' => 'private']);
            if ($path === false) {
                throw new \RuntimeException('Could not store the review image.');
            }
            $this->deleteUploadOnRollback($path, 's3');
            $image = $locked->images()->create([
                'path' => $path,
                'sort_order' => (int) ($locked->images()->max('sort_order') ?? -1) + 1,
                'media_status' => ReviewMediaStatus::Processing,
            ]);
            $this->queueRevision($locked, ReviewModerationAction::AuthorUpload, $actor);

            GenerateReviewImageVariants::dispatch((int) $locked->tenant_id, (int) $image->id, $path)
                ->onQueue('maintenance')->afterCommit();

            return $image;
        }, 3);
    }

    public function removeImage(Review $review, int $imageId, User $actor): void
    {
        DB::transaction(function () use ($review, $imageId, $actor): void {
            $locked = $this->reviewRepository->lockReview($review);
            abort_unless((int) $locked->user_id === (int) $actor->id, 404);
            $this->requireEditable($locked);
            $image = $locked->images()->whereKey($imageId)->lockForUpdate()->firstOrFail();
            $image->delete();
            $this->queueRevision($locked, ReviewModerationAction::AuthorRemoveImage, $actor);
            PurgeReviewImage::dispatch($image->path)->onQueue('maintenance')->afterCommit();
        }, 3);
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

    public function storefrontProductExists(int $tenantId, int $productId): bool
    {
        return $this->reviewRepository->storefrontProductExists($tenantId, $productId);
    }

    public function eligibleItems(int $userId, int $tenantId, int $perPage = 15): LengthAwarePaginator
    {
        return $this->reviewRepository->eligibleItems($tenantId, $userId, $perPage);
    }

    public function findApproved(int $tenantId, int $productId, int $reviewId): ?Review
    {
        return $this->reviewRepository->findApproved($tenantId, $productId, $reviewId);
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

    public function findGlobalDetail(int $reviewId): ?Review
    {
        $review = $this->reviewRepository->findGlobal($reviewId);

        return $review ? $this->reviewRepository->loadModerationDetail($review) : null;
    }

    public function findTenantDetail(int $tenantId, int $reviewId): ?Review
    {
        $review = $this->reviewRepository->findForTenant($tenantId, $reviewId);

        return $review ? $this->reviewRepository->loadModerationDetail($review) : null;
    }

    public function findVendorDetail(int $vendorId, int $tenantId, int $reviewId): ?Review
    {
        $review = $this->reviewRepository->findForVendor($vendorId, $tenantId, $reviewId);

        return $review ? $this->reviewRepository->loadVendorDetail($review) : null;
    }

    public function findTenantQuestionDetail(int $tenantId, int $questionId): ?ProductQuestion
    {
        $question = $this->questionRepository->findForTenant($tenantId, $questionId);

        return $question ? $this->questionRepository->loadTenantDetail($question) : null;
    }

    public function tenantReviewDecision(int $tenantId, Review $review): Review
    {
        if ((int) $review->tenant_id !== $tenantId) {
            throw (new ModelNotFoundException)->setModel(Review::class, [$review->id]);
        }

        return $this->reviewRepository->loadDecisionReferences($review);
    }

    public function tenantQuestionDecision(int $tenantId, ProductQuestion $question): ProductQuestion
    {
        if ((int) $question->tenant_id !== $tenantId) {
            throw (new ModelNotFoundException)->setModel(ProductQuestion::class, [$question->id]);
        }

        return $this->questionRepository->loadDecisionReferences($question);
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
}
