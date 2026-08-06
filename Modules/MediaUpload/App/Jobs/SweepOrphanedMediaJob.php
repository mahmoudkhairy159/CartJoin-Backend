<?php

declare(strict_types=1);

namespace Modules\MediaUpload\App\Jobs;

use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Storage;
use Modules\MediaUpload\App\Enums\MediaStatus;
use Modules\MediaUpload\App\Models\Media;

class SweepOrphanedMediaJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, SerializesModels;

    public function handle(): void
    {
        Media::query()->where('status', MediaStatus::PENDING)->whereNull('owner_id')
            ->where('created_at', '<', now()->subMinutes((int) config('mediaupload.orphan_ttl_minutes', 1440)))
            ->chunkById(100, function ($media): void {
                foreach ($media as $item) {
                    Storage::disk($item->disk)->delete($item->path);
                    $item->delete();
                }
            });
    }
}
