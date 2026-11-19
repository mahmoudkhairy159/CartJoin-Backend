<?php

declare(strict_types=1);

namespace Modules\Commission\App\Jobs;

use App\Contracts\Tenancy\RunsWithoutTenancy;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Modules\Commission\App\Contracts\CommissionAvailabilityInterface;

/** Central finance servicing uses explicit original tenant/order IDs, including restricted stores. */
final class RefreshCommissionAvailability implements RunsWithoutTenancy, ShouldQueue
{
    use Dispatchable, Queueable;

    public int $tries = 3;

    public int $backoff = 10;

    public function __construct(public readonly int $tenantId, public readonly int $orderId)
    {
        $this->onQueue('critical');
        $this->afterCommit();
    }

    public function handle(CommissionAvailabilityInterface $availability): void
    {
        $availability->refreshOrder($this->tenantId, $this->orderId);
    }
}
