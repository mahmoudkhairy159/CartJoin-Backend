<?php

declare(strict_types=1);

namespace Modules\Shipping\App\Jobs;

use App\Contracts\Tenancy\ServicesExistingTenantObligations;
use App\Jobs\Concerns\TenantAwareJob;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Modules\Shipping\App\Contracts\FulfillmentProjectionInterface;
use Modules\Shipping\App\Contracts\FulfillmentProjectionRepositoryInterface;
use Modules\Shipping\App\Services\FulfillmentRollout;

final class ReconcileWholeOrderFulfillment implements ShouldQueue, ServicesExistingTenantObligations
{
    use Dispatchable, Queueable, TenantAwareJob;

    public function __construct(public readonly int $tenantId)
    {
        $this->onQueue('maintenance');
    }

    public function handle(FulfillmentProjectionRepositoryInterface $repository,
        FulfillmentProjectionInterface $projector): void
    {
        if (! FulfillmentRollout::automaticFor($this->tenantId)) {
            return;
        }
        $after = 0;
        do {
            $batch = $repository->due($this->tenantId, $after);
            foreach ($batch as $request) {
                ProjectWholeOrderFulfillment::dispatch($this->tenantId, (int) $request->order_id);
                $after = (int) $request->id;
            }
        } while ($batch->count() === 200);
        $after = 0;
        do {
            $batch = $repository->unrequestedSeals($this->tenantId, $after);
            foreach ($batch as $manifest) {
                $projector->request($this->tenantId, (int) $manifest->order_id);
                $after = (int) $manifest->id;
            }
        } while ($batch->count() === 200);
    }
}
