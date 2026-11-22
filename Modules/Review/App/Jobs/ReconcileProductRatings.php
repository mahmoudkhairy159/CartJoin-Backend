<?php

declare(strict_types=1);

namespace Modules\Review\App\Jobs;

use App\Jobs\Concerns\TenantAwareJob;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\DB;
use Modules\Review\App\Repositories\ProductRatingSummaryRepository;

final class ReconcileProductRatings implements ShouldBeUnique, ShouldQueue
{
    use Queueable, TenantAwareJob;

    private const BATCH_SIZE = 100;

    public int $uniqueFor = 3600;

    public function __construct(public readonly int $tenantId, public readonly int $afterProductId = 0)
    {
        $this->onQueue('maintenance');
    }

    public function uniqueId(): string
    {
        return $this->tenantId.':'.$this->afterProductId;
    }

    public function handle(ProductRatingSummaryRepository $summaries): void
    {
        $candidates = DB::table('reviews')->select('product_id')
            ->where('tenant_id', $this->tenantId)
            ->where('product_id', '>', $this->afterProductId)
            ->union(DB::table('product_rating_summaries')->select('product_id')
                ->where('tenant_id', $this->tenantId)
                ->where('product_id', '>', $this->afterProductId))
            ->orderBy('product_id')
            ->limit(self::BATCH_SIZE)
            ->pluck('product_id');

        foreach ($candidates as $productId) {
            $summaries->recompute($this->tenantId, (int) $productId);
        }

        if ($candidates->count() === self::BATCH_SIZE) {
            self::dispatch($this->tenantId, (int) $candidates->last());
        }
    }
}
