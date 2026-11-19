<?php

declare(strict_types=1);

namespace Modules\Order\App\Jobs;

use App\Contracts\Tenancy\RunsWithoutTenancy;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Modules\Order\App\Contracts\OrderExportServiceInterface;

final class ExportOrders implements RunsWithoutTenancy, ShouldQueue
{
    use Dispatchable, Queueable;

    public int $tries = 1;

    public function __construct(public readonly int $requestId)
    {
        $this->onQueue('exports');
    }

    public function handle(OrderExportServiceInterface $service): void
    {
        $service->process($this->requestId);
    }
}
