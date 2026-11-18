<?php

declare(strict_types=1);

namespace Modules\Storefront\App\Jobs;

use App\Jobs\Concerns\TenantAwareJob;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Modules\Storefront\App\Contracts\StockWatchServiceInterface;

final class NotifyRestockedBuyers implements ShouldQueue
{
    use Dispatchable, Queueable, TenantAwareJob;

    public function __construct(public readonly int $tenantId)
    {
        $this->onQueue('maintenance');
    }

    public function handle(StockWatchServiceInterface $service): void
    {
        $service->notifyAvailable($this->tenantId);
    }
}
