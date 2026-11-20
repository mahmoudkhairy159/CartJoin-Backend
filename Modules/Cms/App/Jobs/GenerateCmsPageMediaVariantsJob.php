<?php

declare(strict_types=1);

namespace Modules\Cms\App\Jobs;

use App\Jobs\Concerns\TenantAwareJob;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\DB;
use Modules\Cms\App\Models\CmsPage;
use Modules\Cms\App\Support\CmsPublication;
use Modules\Core\App\Services\ResponsiveImageService;

class GenerateCmsPageMediaVariantsJob implements ShouldQueue
{
    use Queueable, TenantAwareJob;

    public int $tries = 3;

    public function __construct(public readonly int $tenantId, public readonly int $pageId, public readonly int $mediaId) {}

    public function handle(CmsPublication $publication, ResponsiveImageService $images): void
    {
        DB::transaction(function () use ($publication, $images): void {
            $page = CmsPage::query()->where('tenant_id', $this->tenantId)->lockForUpdate()->find($this->pageId);
            $media = $page?->media()->find($this->mediaId);
            if ($media === null || $media->variants !== null) {
                return;
            }

            $variants = $images->generate($media->disk, $media->path);
            if ($variants === []) {
                return;
            }

            $media->update(['variants' => $variants]);
            $publication->changed($page, 'page.media_variants_generated', ['media_id' => $this->mediaId]);
        });
    }
}
