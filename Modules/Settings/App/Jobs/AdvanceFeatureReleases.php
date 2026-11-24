<?php

declare(strict_types=1);

namespace Modules\Settings\App\Jobs;

use App\Contracts\Tenancy\RunsWithoutTenancy;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Modules\Settings\App\Contracts\FeatureReleaseWorkflowInterface;

final class AdvanceFeatureReleases implements RunsWithoutTenancy, ShouldBeUnique, ShouldQueue
{
    use Dispatchable, Queueable;

    public int $uniqueFor = 60;

    public function __construct()
    {
        $this->onQueue('maintenance');
    }

    public function handle(FeatureReleaseWorkflowInterface $releases): void
    {
        $releases->advanceDue();
    }
}
