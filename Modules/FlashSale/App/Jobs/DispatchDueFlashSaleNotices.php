<?php

declare(strict_types=1);

namespace Modules\FlashSale\App\Jobs;

use App\Contracts\Tenancy\RunsWithoutTenancy;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Modules\FlashSale\App\Repositories\FlashSaleMarketplaceRepository;

final class DispatchDueFlashSaleNotices implements RunsWithoutTenancy, ShouldQueue
{
    use Dispatchable, Queueable;

    public function __construct()
    {
        $this->onQueue('maintenance');
    }

    public function handle(FlashSaleMarketplaceRepository $campaigns): void
    {
        $campaigns->noticeCampaigns(now('UTC'))->whereHas('tenant', fn ($tenant) => $tenant->where('is_active', 1))
            ->select('tenant_id')->distinct()->chunkById(100, function ($tenants): void {
                foreach ($tenants as $tenant) {
                    DeliverFlashSaleReminders::dispatch((int) $tenant->tenant_id)->onQueue('maintenance');
                }
            }, 'tenant_id');
    }
}
