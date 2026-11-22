<?php

declare(strict_types=1);

namespace Modules\Shipping\App\Jobs;

use App\Contracts\Tenancy\ServicesExistingTenantObligations;
use App\Jobs\Concerns\TenantAwareJob;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Modules\Shipping\App\Contracts\FulfillmentProjectionInterface;

final class ProjectWholeOrderFulfillment implements ShouldQueue, ServicesExistingTenantObligations
{
    use Dispatchable, Queueable, TenantAwareJob;

    public int $tries = 1; // Durable request state owns bounded retries and attention escalation.

    public int $timeout = 90;

    public function __construct(public readonly int $tenantId, public readonly int $orderId)
    {
        $this->onQueue('critical');
        $this->afterCommit();
    }

    public function handle(FulfillmentProjectionInterface $projector): void
    {
        $projector->project($this->tenantId, $this->orderId);
    }
}
