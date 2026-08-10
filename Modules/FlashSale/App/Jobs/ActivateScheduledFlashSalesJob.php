<?php

declare(strict_types=1);

namespace Modules\FlashSale\App\Jobs;

use App\Jobs\Concerns\TenantAwareJob;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;
use Modules\FlashSale\App\Contracts\FlashSaleServiceInterface;

class ActivateScheduledFlashSalesJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels, TenantAwareJob;

    public int $tries = 3;

    public int $timeout = 60;

    public function __construct(public readonly int $tenantId) {}

    public function handle(FlashSaleServiceInterface $service): void
    {
        try {
            $service->activateScheduled();
        } catch (\Throwable $e) {
            Log::error('ActivateScheduledFlashSalesJob failed', ['error' => $e->getMessage()]);
            throw $e;
        }
    }
}
