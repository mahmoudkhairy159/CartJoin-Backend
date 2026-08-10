<?php

declare(strict_types=1);

namespace Modules\Loyalty\App\Jobs;

use App\Jobs\Concerns\TenantAwareJob;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Modules\Loyalty\App\Models\LoyaltyAccount;
use Modules\Loyalty\App\Services\LoyaltyTierEvaluationService;

/**
 * Re-evaluate tiers for all active accounts, recording append-only history.
 * Idempotent because an unchanged qualification produces no new history row.
 */
final class RecalculateLoyaltyTiersJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels, TenantAwareJob;

    public function __construct(public readonly int $tenantId)
    {
        $this->onQueue((string) config('loyalty.queues.tiers', 'default'));
    }

    public function handle(LoyaltyTierEvaluationService $service): void
    {
        $batch = (int) config('loyalty.tier_recalculation_batch_size', 500);
        LoyaltyAccount::query()
            ->where('tenant_id', $this->tenantId)
            ->select(['tenant_id', 'id'])
            ->chunkById($batch, function ($accounts) use ($service): void {
                foreach ($accounts as $account) {
                    $service->evaluateForAccount((int) $account->tenant_id, (int) $account->id);
                }
            });
    }
}
