<?php

declare(strict_types=1);

namespace Modules\Order\App\Jobs;

use App\Jobs\Concerns\TenantAwareJob;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Modules\Order\App\Contracts\OrderQuantityReductionServiceInterface;

final class ReconcileOrderQuantityReductions implements ShouldQueue
{
    use Dispatchable, Queueable, TenantAwareJob;

    public function __construct(public readonly int $tenantId, public readonly ?int $receiptId = null)
    {
        $this->onQueue($receiptId === null ? 'maintenance' : 'critical');
    }

    public function handle(OrderQuantityReductionServiceInterface $reductions): void
    {
        $reductions->reconcile($this->tenantId, $this->receiptId);
    }
}
