<?php

declare(strict_types=1);

namespace Modules\Cms\App\Jobs;

use App\Contracts\Tenancy\RunsWithoutTenancy;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Storage;
use Modules\Core\App\Services\ResponsiveImageService;

class DeleteCmsPageMediaObjectsJob implements RunsWithoutTenancy, ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public function __construct(private readonly string $disk, private readonly array $paths) {}

    public function handle(ResponsiveImageService $images): void
    {
        $paths = array_values($this->paths);
        if ($paths === []) {
            return;
        }

        $images->delete($this->disk, array_shift($paths));
        if ($paths !== [] && ! Storage::disk($this->disk)->delete($paths)) {
            throw new \RuntimeException('CMS media object removal failed.');
        }
    }
}
