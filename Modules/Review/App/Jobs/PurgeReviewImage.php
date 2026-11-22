<?php

declare(strict_types=1);

namespace Modules\Review\App\Jobs;

use App\Contracts\Tenancy\RunsWithoutTenancy;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use Modules\Core\App\Services\ResponsiveImageService;
use Modules\Review\App\Enums\ReviewMediaStatus;
use Modules\Review\App\Models\ReviewImage;
use RuntimeException;

final class PurgeReviewImage implements RunsWithoutTenancy, ShouldQueue
{
    use Queueable;

    public int $tries = 5;

    public array $backoff = [15, 60, 300, 900];

    public function __construct(public readonly string $path, public readonly bool $originalOnly = false) {}

    public function handle(ResponsiveImageService $images): void
    {
        if (! ReviewImage::isManagedPath($this->path)) {
            return;
        }

        if (! $this->originalOnly) {
            // Older records could share a key. Keep derivatives for every other live reference.
            if (! $this->isReferenced([ReviewMediaStatus::Processing, ReviewMediaStatus::Ready, ReviewMediaStatus::Approved])) {
                $images->delete('s3', $this->path);
            }

            return;
        }

        // Coordinate source-only deletion with the lock used by ResponsiveImageService.
        $lock = 'responsive-image:'.hash('sha256', 's3:'.$this->path);
        Cache::lock($lock, 90)->block(8, function (): void {
            if (! $this->isReferenced([ReviewMediaStatus::Processing]) && ! Storage::disk('s3')->delete($this->path)) {
                throw new RuntimeException('Could not remove the quarantined review image.');
            }
        });
    }

    /** @param list<ReviewMediaStatus> $states */
    private function isReferenced(array $states): bool
    {
        return ReviewImage::query()->where('path', $this->path)
            ->where(fn (Builder $query) => $query->whereNull('media_status')->orWhereIn('media_status', $states))
            ->exists();
    }
}
