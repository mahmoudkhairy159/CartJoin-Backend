<?php

declare(strict_types=1);

namespace Modules\Reports\App\Jobs;

use App\Contracts\Tenancy\RunsWithoutTenancy;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Modules\Reports\App\Contracts\MerchantLifecycleReportServiceInterface;

final class ReconcileMerchantLifecycleWork implements RunsWithoutTenancy, ShouldQueue
{
    use Queueable;

    public function __construct()
    {
        $this->onQueue('maintenance');
    }

    public function handle(MerchantLifecycleReportServiceInterface $service): void
    {
        $service->repair();
    }
}
