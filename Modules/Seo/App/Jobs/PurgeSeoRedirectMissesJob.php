<?php

declare(strict_types=1);

namespace Modules\Seo\App\Jobs;

use App\Contracts\Tenancy\RunsWithoutTenancy;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Modules\Seo\App\Repositories\SeoRedirectMissRepository;

final class PurgeSeoRedirectMissesJob implements RunsWithoutTenancy, ShouldQueue
{
    use Queueable;

    public function handle(SeoRedirectMissRepository $misses): void
    {
        $misses->purge();
    }
}
