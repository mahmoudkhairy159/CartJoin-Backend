<?php

declare(strict_types=1);

namespace Modules\Order\App\Jobs;

use App\Contracts\Tenancy\ServicesExistingTenantObligations;
use App\Jobs\Concerns\TenantAwareJob;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Modules\Order\App\Contracts\FulfillmentPublicationRepositoryInterface;

final class PublishPendingFulfillmentReceipts implements ShouldQueue, ServicesExistingTenantObligations
{
    use Dispatchable, Queueable, TenantAwareJob;

    public function __construct(public readonly int $tenantId)
    {
        $this->onQueue('maintenance');
    }

    public function handle(FulfillmentPublicationRepositoryInterface $repository): void
    {
        $after = 0;
        do {
            $batch = $repository->due($this->tenantId, $after);
            foreach ($batch as $row) {
                PublishFulfillmentReceipt::dispatch($this->tenantId, (int) $row->receipt_id);
                $after = (int) $row->id;
            }
        } while ($batch->count() === 200);
    }
}
