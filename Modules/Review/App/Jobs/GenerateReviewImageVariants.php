<?php

declare(strict_types=1);

namespace Modules\Review\App\Jobs;

use App\Jobs\Concerns\TenantAwareJob;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Modules\Core\App\Services\ResponsiveImageService;
use Modules\Review\App\Models\ReviewImage;

final class GenerateReviewImageVariants implements ShouldQueue
{
    use Queueable, TenantAwareJob;

    public int $tries = 3;

    public function __construct(
        public readonly int $tenantId,
        public readonly int $imageId,
        public readonly string $path,
    ) {}

    public function handle(ResponsiveImageService $images): void
    {
        $target = ReviewImage::query()
            ->whereKey($this->imageId)
            ->where('path', $this->path)
            ->whereHas('review', fn ($query) => $query->where('tenant_id', $this->tenantId))
            ->whereNull('image_variants');

        if (! $target->exists()) {
            return;
        }

        $variants = $images->generate('s3', $this->path, preserveOriginal: false);
        if ($variants !== []) {
            $target->toBase()->update(['image_variants' => json_encode($variants, JSON_THROW_ON_ERROR)]);
        }
    }
}
