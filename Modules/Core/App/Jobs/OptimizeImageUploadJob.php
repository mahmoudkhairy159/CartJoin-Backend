<?php

declare(strict_types=1);

namespace Modules\Core\App\Jobs;

use App\Contracts\Tenancy\RunsWithoutTenancy;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Modules\Core\App\Services\ResponsiveImageService;

final class OptimizeImageUploadJob implements RunsWithoutTenancy, ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public int $timeout = 60;

    public function __construct(
        public readonly string $disk,
        public readonly string $path,
        public readonly bool $preserveOriginal,
    ) {}

    public function handle(ResponsiveImageService $images): void
    {
        $images->generate($this->disk, $this->path, $this->preserveOriginal);
    }
}
