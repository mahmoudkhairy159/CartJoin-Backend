<?php

declare(strict_types=1);

namespace Modules\Inventory\App\Jobs;

use App\Jobs\Concerns\TenantAwareJob;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Modules\Inventory\App\Contracts\InventoryServiceInterface;

class ReleaseExpiredReservationsJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels, TenantAwareJob;

    public int $tries = 3;

    public int $timeout = 60;

    public function __construct(public readonly int $tenantId) {}

    public function handle(InventoryServiceInterface $inventoryService): void
    {
        $inventoryService->releaseExpiredReservations();
    }
}
