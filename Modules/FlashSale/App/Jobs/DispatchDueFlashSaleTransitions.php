<?php

declare(strict_types=1);

namespace Modules\FlashSale\App\Jobs;

use App\Contracts\Tenancy\RunsWithoutTenancy;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Database\Query\Builder;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Support\Facades\DB;
use Modules\FlashSale\App\Enums\FlashSaleStatus;

final class DispatchDueFlashSaleTransitions implements RunsWithoutTenancy, ShouldQueue
{
    use Dispatchable, Queueable;

    public function __construct()
    {
        $this->onQueue('maintenance');
    }

    public function handle(): void
    {
        $at = now();
        $campaigns = DB::table('flash_sales')
            ->join('tenants', 'tenants.id', '=', 'flash_sales.tenant_id')
            ->where('tenants.is_active', 1)
            ->whereNotNull('flash_sales.published_at')
            ->whereNull('flash_sales.archived_at');

        $this->dispatchToDueTenants((clone $campaigns)->where('flash_sales.status', FlashSaleStatus::DRAFT->value)
            ->where('flash_sales.starts_at', '<=', $at)->where('flash_sales.ends_at', '>', $at), ActivateScheduledFlashSalesJob::class);
        $this->dispatchToDueTenants($campaigns->whereIn('flash_sales.status', [FlashSaleStatus::DRAFT->value, FlashSaleStatus::ACTIVE->value])
            ->where('flash_sales.ends_at', '<=', $at), EndExpiredFlashSalesJob::class);
    }

    /** @param class-string<ActivateScheduledFlashSalesJob|EndExpiredFlashSalesJob> $job */
    private function dispatchToDueTenants(Builder $campaigns, string $job): void
    {
        $campaigns->select('flash_sales.tenant_id')->distinct()->chunkById(200, static function ($tenants) use ($job): void {
            foreach ($tenants as $tenant) {
                $job::dispatch((int) $tenant->tenant_id)->onQueue('maintenance');
            }
        }, 'flash_sales.tenant_id', 'tenant_id');
    }
}
