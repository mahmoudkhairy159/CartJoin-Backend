<?php

declare(strict_types=1);

namespace Modules\Reports\App\Jobs;

use App\Contracts\Tenancy\RunsWithoutTenancy;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Modules\Reports\App\Contracts\CohortReportServiceInterface;

final class GenerateCustomerCohortSnapshot implements RunsWithoutTenancy, ShouldQueue
{
    use Dispatchable,Queueable;

    public int $tries = 1;

    public function __construct(public readonly int $generationId)
    {
        $this->onQueue('exports');
    }

    public function handle(CohortReportServiceInterface $service): void
    {
        $service->process($this->generationId);
    }
}
