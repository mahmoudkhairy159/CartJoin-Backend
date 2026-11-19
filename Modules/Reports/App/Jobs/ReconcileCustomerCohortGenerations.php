<?php

declare(strict_types=1);

namespace Modules\Reports\App\Jobs;

use App\Contracts\Tenancy\RunsWithoutTenancy;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Modules\Reports\App\Contracts\CohortReportServiceInterface;

final class ReconcileCustomerCohortGenerations implements RunsWithoutTenancy, ShouldQueue
{
    use Queueable;

    public function __construct()
    {
        $this->onQueue('maintenance');
    }

    public function handle(CohortReportServiceInterface $service): void
    {
        $service->repair();
    }
}
