<?php

declare(strict_types=1);

namespace Modules\Review\App\Jobs;

use App\Jobs\Concerns\TenantAwareJob;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\DB;
use Modules\Core\App\Services\ResponsiveImageService;
use Modules\Review\App\Enums\ReviewMediaStatus;
use Modules\Review\App\Enums\ReviewStatus;
use Modules\Review\App\Models\Review;
use Modules\Review\App\Models\ReviewImage;
use Throwable;

final class GenerateReviewImageVariants implements ShouldBeUnique, ShouldQueue
{
    use Queueable, TenantAwareJob;

    public int $tries = 3;

    public int $uniqueFor = 900;

    public array $backoff = [30, 120];

    public function __construct(
        public readonly int $tenantId,
        public readonly int $imageId,
        public readonly string $path,
    ) {}

    public function uniqueId(): string
    {
        return "{$this->tenantId}:{$this->imageId}";
    }

    public function handle(ResponsiveImageService $images): void
    {
        if (! ReviewImage::isManagedPath($this->path)) {
            return;
        }

        $image = $this->target()->first();
        if ($image === null) {
            return;
        }
        if ($image->media_status !== null && $image->media_status !== ReviewMediaStatus::Processing) {
            $this->queuePurge(originalOnly: $image->media_status !== ReviewMediaStatus::Failed);

            return;
        }

        $legacyVariants = $image->media_status === null ? $image->safeVariants($image->image_variants ?? []) : [];
        $variants = $legacyVariants ?: $image->safeVariants($images->generate('s3', $this->path));

        $this->persistOutcome((int) $image->review_id, $variants, $legacyVariants !== []);
    }

    public function failed(?Throwable $exception): void
    {
        if (ReviewImage::isManagedPath($this->path) && ($image = $this->target()->first()) !== null) {
            $legacyVariants = $image->media_status === null ? $image->safeVariants($image->image_variants ?? []) : [];
            $this->persistOutcome((int) $image->review_id, $legacyVariants, $legacyVariants !== []);
        }
    }

    private function target(): Builder
    {
        return ReviewImage::query()
            ->whereKey($this->imageId)
            ->where('path', $this->path)
            ->whereHas('review', fn (Builder $query) => $query->where('tenant_id', $this->tenantId));
    }

    private function persistOutcome(int $reviewId, array $variants, bool $knownLegacyVariants): void
    {
        DB::transaction(function () use ($reviewId, $variants, $knownLegacyVariants): void {
            $review = Review::query()->where('tenant_id', $this->tenantId)->whereKey($reviewId)->lockForUpdate()->first();
            $image = $review?->images()->whereKey($this->imageId)->where('path', $this->path)->lockForUpdate()->first();
            if ($image === null) {
                // The review or image was removed while the renderer held the source.
                $this->queuePurge(originalOnly: false);

                return;
            }

            $previous = $image->media_status;
            if ($previous !== null && $previous !== ReviewMediaStatus::Processing) {
                return;
            }

            $status = match (true) {
                $variants === [] => ReviewMediaStatus::Failed,
                $knownLegacyVariants && $previous === null && $review->status === ReviewStatus::APPROVED => ReviewMediaStatus::Approved,
                default => ReviewMediaStatus::Ready,
            };
            $image->forceFill(['image_variants' => $variants ?: null, 'media_status' => $status])->save();
            if ($previous === ReviewMediaStatus::Processing
                || ($status === ReviewMediaStatus::Ready && ! $knownLegacyVariants && $review->status === ReviewStatus::PENDING)) {
                $review->update(['revision' => (int) $review->revision + 1]);
            }

            $this->queuePurge(originalOnly: $status !== ReviewMediaStatus::Failed);
        }, 3);
    }

    private function queuePurge(bool $originalOnly): void
    {
        PurgeReviewImage::dispatch($this->path, $originalOnly)->onQueue('maintenance')->afterCommit();
    }
}
