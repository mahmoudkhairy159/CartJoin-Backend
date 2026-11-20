<?php

declare(strict_types=1);

namespace Modules\Banner\App\Jobs;

use App\Jobs\Concerns\TenantAwareJob;
use App\Scopes\ActiveScope;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\DB;
use Modules\Banner\App\Models\Banner;
use Modules\Core\App\Services\ResponsiveImageService;

final class StoreBannerImageSourcesJob implements ShouldQueue
{
    use Queueable, TenantAwareJob;

    public int $tries = 3;

    public int $timeout = 60;

    public function __construct(
        public readonly int $tenantId,
        public readonly int $bannerId,
        public readonly string $path,
    ) {}

    public function handle(ResponsiveImageService $images): void
    {
        $variants = $images->generate('s3', $this->path, false);
        if ($variants === []) {
            return;
        }

        DB::transaction(function () use ($variants): void {
            $banner = Banner::query()->withoutGlobalScope(ActiveScope::class)
                ->where('tenant_id', $this->tenantId)->lockForUpdate()->find($this->bannerId);
            $paths = $banner?->retainedImagePaths() ?? [];
            if (! in_array($this->path, $paths, true)) {
                return;
            }

            $sources = array_intersect_key($banner->image_sources ?? [], array_flip($paths));
            $sources[$this->path] = $variants;
            $banner->image_sources = $sources;
            Banner::withoutTimestamps(fn () => $banner->saveQuietly());
        });
    }
}
