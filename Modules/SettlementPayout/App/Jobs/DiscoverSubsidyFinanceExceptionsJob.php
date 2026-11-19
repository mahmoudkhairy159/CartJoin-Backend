<?php

declare(strict_types=1);

namespace Modules\SettlementPayout\App\Jobs;

use App\Contracts\Tenancy\RunsWithoutTenancy;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Modules\SettlementPayout\App\Contracts\SettlementFinanceExceptionServiceInterface;

final class DiscoverSubsidyFinanceExceptionsJob implements RunsWithoutTenancy, ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public int $uniqueFor = 300;

    public function __construct()
    {
        $this->onQueue('maintenance');
    }

    public function handle(SettlementFinanceExceptionServiceInterface $exceptions): void
    {
        $exceptions->discoverSubsidyHolds();
    }
}
