<?php

declare(strict_types=1);

namespace Modules\Review\App\Jobs;

use App\Jobs\Concerns\TenantAwareJob;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Foundation\Queue\Queueable;
use Modules\Review\App\Enums\ReviewMediaStatus;
use Modules\Review\App\Models\ReviewImage;

final class ReconcileReviewImages implements ShouldBeUnique, ShouldQueue
{
    use Queueable, TenantAwareJob;

    private const BATCH_SIZE = 100;

    public int $uniqueFor = 900;

    public function __construct(public readonly int $tenantId) {}

    public function uniqueId(): string
    {
        return (string) $this->tenantId;
    }

    public function handle(): void
    {
        $remaining = self::BATCH_SIZE;
        $candidates = ReviewImage::query()->select('id', 'path')
            ->whereLike('path', ReviewImage::FILES_DIRECTORY.'/%')
            ->whereHas('review', fn (Builder $query) => $query->where('tenant_id', $this->tenantId))
            ->where(fn (Builder $query) => $query->whereNull('media_status')
                ->orWhere(fn (Builder $pending) => $pending
                    ->where('media_status', ReviewMediaStatus::Processing->value)
                    ->where('updated_at', '<=', now()->subMinutes(15))))
            ->lazyById(self::BATCH_SIZE);

        foreach ($candidates as $image) {
            if (! ReviewImage::isManagedPath((string) $image->path)) {
                continue;
            }

            GenerateReviewImageVariants::dispatch($this->tenantId, (int) $image->id, (string) $image->path)
                ->onQueue('maintenance');
            if (--$remaining === 0) {
                break;
            }
        }
    }
}
