<?php

declare(strict_types=1);

namespace Modules\GiftCard\App\Jobs;

use App\Jobs\Concerns\TenantAwareJob;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;
use Modules\GiftCard\App\Services\GiftCardReconciliationService;

final class ReconcileGiftCardsJob implements ShouldQueue
{
    use Dispatchable,InteractsWithQueue,Queueable,SerializesModels,TenantAwareJob;

    public function __construct(public readonly int $tenantId)
    {
        $this->onQueue((string) config('giftcard.queues.maintenance', 'maintenance'));
    }

    public function handle(GiftCardReconciliationService $service): void
    {
        $m = $service->forTenant($this->tenantId);
        if ($m->isNotEmpty()) {
            Log::warning('Gift-card reconciliation mismatches detected.', ['tenant_id' => $this->tenantId, 'count' => $m->count(), 'public_ids' => $m->pluck('public_id')->all()]);
        }
    }
}
