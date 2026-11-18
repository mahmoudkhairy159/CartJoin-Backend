<?php

declare(strict_types=1);

namespace Modules\Storefront\App\Jobs;

use App\Contracts\Tenancy\RunsWithoutTenancy;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Modules\Storefront\App\Contracts\DiscoveryServiceInterface;

final class SweepDiscoveryIndex implements RunsWithoutTenancy, ShouldQueue
{
    use Dispatchable, Queueable;

    public int $tries = 3;

    public function __construct()
    {
        $this->onQueue('maintenance');
    }

    public function handle(DiscoveryServiceInterface $service): void
    {
        $service->queueReconciliation();
    }
}
