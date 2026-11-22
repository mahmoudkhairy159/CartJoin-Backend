<?php

declare(strict_types=1);

namespace Modules\RecommendationEngine\App\Jobs;

use App\Jobs\Concerns\TenantAwareJob;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Support\Facades\DB;

final class PruneRecommendationMetricReceipts implements ShouldQueue
{
    use Dispatchable, Queueable, TenantAwareJob;

    public function __construct(public readonly int $tenantId)
    {
        $this->onQueue('maintenance');
    }

    public function handle(): void
    {
        DB::table('recommendation_metric_receipts')->where('tenant_id', $this->tenantId)
            ->where('day', '<', RecordRecommendationImpressionJob::receiptCutoff())->delete();
    }
}
