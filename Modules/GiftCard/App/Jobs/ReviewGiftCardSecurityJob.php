<?php

declare(strict_types=1);

namespace Modules\GiftCard\App\Jobs;

use App\Jobs\Concerns\TenantAwareJob;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\Middleware\WithoutOverlapping;
use Modules\GiftCard\App\Services\GiftCardCaseNotifier;
use Modules\GiftCard\App\Services\GiftCardExportService;
use Modules\GiftCard\App\Services\GiftCardReconciliationRunService;
use Modules\GiftCard\App\Services\GiftCardSecurityService;

final class ReviewGiftCardSecurityJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, TenantAwareJob;

    public int $tries = 3;

    public function __construct(public readonly int $tenantId)
    {
        $this->onQueue((string) config('giftcard.queues.maintenance', 'maintenance'));
    }

    public function middleware(): array
    {
        return [(new WithoutOverlapping('gift-card-security:'.$this->tenantId))->dontRelease()->expireAfter(300)];
    }

    public function handle(GiftCardSecurityService $security, GiftCardCaseNotifier $notifier, GiftCardExportService $exports, GiftCardReconciliationRunService $runs): void
    {
        $runs->recoverQueued($this->tenantId);
        $exports->recoverQueued($this->tenantId);
        $security->scan($this->tenantId);
        $notifier->queueDue($this->tenantId);
        $exports->prune($this->tenantId);
    }
}
