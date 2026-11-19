<?php

declare(strict_types=1);

namespace Modules\ShippingProvider\App\Jobs;

use App\Jobs\Concerns\TenantAwareJob;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Modules\ShippingProvider\App\Contracts\BostaReturnPickupServiceInterface;

final class ProcessBostaReturnPickup implements ShouldQueue
{
    use Dispatchable, Queueable, TenantAwareJob;

    public function __construct(public readonly int $tenantId, public readonly int $pickupId)
    {
        $this->onQueue('default');
    }

    public function handle(BostaReturnPickupServiceInterface $service): void
    {
        $service->process($this->tenantId, $this->pickupId);
    }
}
