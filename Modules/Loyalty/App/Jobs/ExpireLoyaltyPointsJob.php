<?php

declare(strict_types=1);

namespace Modules\Loyalty\App\Jobs;

use App\Jobs\Concerns\TenantAwareJob;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Modules\Loyalty\App\Enums\LoyaltyLotStatus;
use Modules\Loyalty\App\Models\LoyaltyPointLot;
use Modules\Loyalty\App\Services\LoyaltyExpiryService;

/**
 * Expire point lots whose expiry has passed and that are not fully reserved.
 * Bounded chunks; idempotent because expired lots move out of the available set.
 */
final class ExpireLoyaltyPointsJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels, TenantAwareJob;

    public function __construct(public readonly int $tenantId)
    {
        $this->onQueue((string) config('loyalty.queues.expiry', 'maintenance'));
    }

    public function handle(LoyaltyExpiryService $service): void
    {
        $service->applyWindDownDeadlines($this->tenantId);
        $batch = (int) config('loyalty.expiry_batch_size', 500);
        $baseQuery = LoyaltyPointLot::query()
            ->where('status', LoyaltyLotStatus::AVAILABLE->value)
            ->whereColumn('reserved_points', '<', 'remaining_points')
            ->whereNotNull('expires_at')
            ->where('expires_at', '<=', now())
            ->where('tenant_id', $this->tenantId);

        $baseQuery->select(['tenant_id', 'loyalty_account_id'])
            ->distinct()
            ->chunkById($batch, function ($rows) use ($service): void {
                foreach ($rows as $row) {
                    $service->expireDueLots((int) $row->tenant_id, (int) $row->loyalty_account_id);
                }
            }, 'loyalty_account_id');
    }
}
