<?php

declare(strict_types=1);

namespace Modules\Cms\App\Jobs;

use App\Contracts\Tenancy\RunsWithoutTenancy;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Storage;

class DeleteCmsPageMediaObjectsJob implements RunsWithoutTenancy, ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public function __construct(private readonly string $disk, private readonly array $paths) {}

    public function handle(): void
    {
        if (! Storage::disk($this->disk)->delete($this->paths)) {
            throw new \RuntimeException('CMS media object removal failed.');
        }
    }
}
