<?php

declare(strict_types=1);

namespace Modules\Reports\App\Jobs;

use App\Contracts\Tenancy\RunsWithoutTenancy;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Modules\Reports\App\Contracts\ShoppingFunnelReportServiceInterface;

final class ReconcileShoppingFunnelWork implements RunsWithoutTenancy, ShouldQueue
{
    use Queueable;

    public function __construct()
    {
        $this->onQueue('maintenance');
    }

    public function handle(ShoppingFunnelReportServiceInterface $service): void
    {
        $service->repair();
    }
}
