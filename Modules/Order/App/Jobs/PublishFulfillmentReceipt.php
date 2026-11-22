<?php

declare(strict_types=1);

namespace Modules\Order\App\Jobs;

use App\Contracts\Tenancy\ServicesExistingTenantObligations;
use App\Jobs\Concerns\TenantAwareJob;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Modules\Order\App\Contracts\FulfillmentPublicationInterface;

final class PublishFulfillmentReceipt implements ShouldQueue, ServicesExistingTenantObligations
{
    use Dispatchable, Queueable, TenantAwareJob;

    public int $tries = 1;

    public int $timeout = 90;

    public function __construct(public readonly int $tenantId, public readonly int $receiptId)
    {
        $this->onQueue('critical');
        $this->afterCommit();
    }

    public function handle(FulfillmentPublicationInterface $publications): void
    {
        $publications->publish($this->tenantId, $this->receiptId);
    }
}
