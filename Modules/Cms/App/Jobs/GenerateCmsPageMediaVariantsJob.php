<?php

declare(strict_types=1);

namespace Modules\Cms\App\Jobs;

use App\Jobs\Concerns\TenantAwareJob;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Modules\Cms\App\Models\CmsPage;
use Modules\Cms\App\Support\CmsPublication;

class GenerateCmsPageMediaVariantsJob implements ShouldQueue
{
    use Queueable, TenantAwareJob;

    public int $tries = 3;

    public function __construct(public readonly int $tenantId, public readonly int $pageId, public readonly int $mediaId) {}

    public function handle(CmsPublication $publication): void
    {
        if (! function_exists('imagewebp')) {
            return;
        }

        DB::transaction(function () use ($publication): void {
            $page = CmsPage::query()->where('tenant_id', $this->tenantId)->lockForUpdate()->find($this->pageId);
            $media = $page?->media()->find($this->mediaId);
            if ($media === null || ($media->variants !== null) || $media->width <= 480 || $media->mime_type === 'image/gif') {
                return;
            }

            $storage = Storage::disk($media->disk);
            $bytes = $storage->get($media->path);
            $source = $bytes !== null ? @imagecreatefromstring($bytes) : false;
            if ($source === false) {
                return;
            }

            $variants = [];
            foreach ([480, 960] as $width) {
                if ($width >= $media->width) {
                    break;
                }
                $height = max(1, (int) round($media->height * ($width / $media->width)));
                $target = imagecreatetruecolor($width, $height);
                imagealphablending($target, false);
                imagesavealpha($target, true);
                imagecopyresampled($target, $source, 0, 0, 0, 0, $width, $height, $media->width, $media->height);
                $stream = fopen('php://temp', 'w+b');
                try {
                    $path = $media->path.'.'.$width.'.webp';
                    if (! imagewebp($target, $stream, 82)) {
                        throw new \RuntimeException('CMS image variant encoding failed.');
                    }
                    rewind($stream);
                    if (! $storage->put($path, $stream, ['visibility' => 'private', 'ContentType' => 'image/webp'])) {
                        throw new \RuntimeException('CMS image variant storage failed.');
                    }
                    $variants[] = ['width' => $width, 'height' => $height, 'path' => $path];
                } finally {
                    fclose($stream);
                }
            }

            $media->update(['variants' => $variants]);
            $publication->changed($page, 'page.media_variants_generated', ['media_id' => $this->mediaId]);
        });
    }
}
