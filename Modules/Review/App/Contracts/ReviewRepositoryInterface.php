<?php

declare(strict_types=1);

namespace Modules\Review\App\Contracts;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Modules\Review\App\Enums\ReviewModerationAction;
use Modules\Review\App\Enums\ReviewStatus;
use Modules\Review\App\Enums\ReviewVoteType;
use Modules\Review\App\Models\Review;
use Modules\Review\App\Models\ReviewImage;
use Modules\Tenant\App\Models\TenantSetting;

interface ReviewRepositoryInterface
{
    public function lockReview(Review $review): Review;

    public function recordModeration(
        Review $review,
        ReviewModerationAction $action,
        ?ReviewStatus $previousStatus,
        ?ReviewStatus $status,
        ?Model $actor,
        ?string $reason = null,
    ): void;

    public function autoApprove(int $tenantId): bool;

    public function updateAutoApprove(int $tenantId, bool $autoApprove): void;

    public function inboxInvitationsEnabled(int $tenantId): bool;

    public function updateInboxInvitations(int $tenantId, bool $enabled): TenantSetting;

    public function create(array $data): Review;

    public function update(array $data, $id): Review;

    public function findDeliveredOrderItem(int $orderItemId, int $userId, int $tenantId, int $productId): ?object;

    public function eligibleItems(int $tenantId, int $userId, int $perPage): LengthAwarePaginator;

    public function storefrontProductExists(int $tenantId, int $productId): bool;

    public function listApprovedForProduct(int $tenantId, int $productId, array $filters = [], int $perPage = 15): LengthAwarePaginator;

    public function listForUser(int $userId, int $tenantId, array $filters = [], int $perPage = 15): LengthAwarePaginator;

    public function findApproved(int $tenantId, int $productId, int $reviewId): ?Review;

    public function findForUser(int $userId, int $tenantId, int $reviewId): ?Review;

    public function listForTenant(int $tenantId, array $filters = [], int $perPage = 15): LengthAwarePaginator;

    public function findForTenant(int $tenantId, int $reviewId): ?Review;

    public function listForVendor(int $vendorId, int $tenantId, array $filters = [], int $perPage = 15): LengthAwarePaginator;

    public function findForVendor(int $vendorId, int $tenantId, int $reviewId): ?Review;

    public function listGlobal(array $filters = [], int $perPage = 15): LengthAwarePaginator;

    public function loadModerationDetail(Review $review): Review;

    public function loadVendorDetail(Review $review): Review;

    public function loadDecisionReferences(Review $review): Review;

    public function findGlobal(int $reviewId): ?Review;

    public function existsForUserProduct(int $userId, int $tenantId, int $productId): bool;

    public function lockReviews(int ...$ids): Collection;

    public function transferReview(Review $review, int $survivorId): void;

    public function withdraw(Review $review): void;

    public function disposeQuestions(int $customerId, ?int $survivorId = null): void;

    public function removeVotesBy(int $customerId, ?int $reviewId = null): void;

    public function lockSettingsTenant(int $tenantId): void;

    public function currentReview(Review $review): Review;

    public function advanceRevision(Review $review, ReviewStatus $status): void;

    public function hasProcessingMedia(Review $review): bool;

    public function approveReadyMedia(Review $review): void;

    public function imagePaths(Review $review): array;

    public function imageCount(Review $review): int;

    public function addProcessingImage(Review $review, string $path): ReviewImage;

    public function removeImage(Review $review, int $imageId): string;

    public function recordVote(Review $review, int $userId, ReviewVoteType $vote): void;
}
