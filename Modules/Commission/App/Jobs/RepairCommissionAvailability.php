<?php

declare(strict_types=1);

namespace Modules\Commission\App\Jobs;

use App\Contracts\Tenancy\RunsWithoutTenancy;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Modules\Commission\App\Contracts\CommissionAvailabilityInterface;

final class RepairCommissionAvailability implements RunsWithoutTenancy, ShouldQueue
{
    use Queueable;

    public function __construct()
    {
        $this->onQueue('maintenance');
    }

    public function handle(CommissionAvailabilityInterface $availability): void
    {
        $availability->repair();
    }
}
