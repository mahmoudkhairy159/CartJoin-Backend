<?php

declare(strict_types=1);

namespace Modules\GiftCard\App\Jobs;

use App\Jobs\Concerns\TenantAwareJob;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Modules\GiftCard\App\Services\GiftCardPurchaseService;

final class RecoverGiftCardPurchasesJob implements ShouldQueue
{
    use Dispatchable, Queueable, TenantAwareJob;

    public function __construct(public readonly int $tenantId)
    {
        $this->onQueue((string) config('giftcard.queues.maintenance', 'maintenance'));
    }

    public function handle(GiftCardPurchaseService $purchases): void
    {
        $purchases->recover($this->tenantId);
    }
}
