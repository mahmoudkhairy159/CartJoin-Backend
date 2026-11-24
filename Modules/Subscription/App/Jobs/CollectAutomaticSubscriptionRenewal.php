<?php

declare(strict_types=1);

namespace Modules\Subscription\App\Jobs;

use App\Contracts\Tenancy\ServicesExistingTenantObligations;
use App\Jobs\Concerns\TenantAwareJob;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Modules\Subscription\App\Services\AutomaticSubscriptionRenewal;

final class CollectAutomaticSubscriptionRenewal implements ShouldQueue, ShouldBeUnique, ServicesExistingTenantObligations
{
    use Dispatchable, Queueable, TenantAwareJob;

    public int $tries = 1;

    public int $uniqueFor = 1800;

    public function __construct(public readonly int $tenantId, public readonly int $invoiceId)
    {
        $this->onQueue('critical');
    }

    public function uniqueId(): string
    {
        return $this->tenantId.':'.$this->invoiceId;
    }

    public function handle(AutomaticSubscriptionRenewal $renewal): void
    {
        $renewal->collect($this->tenantId, $this->invoiceId);
    }
}
