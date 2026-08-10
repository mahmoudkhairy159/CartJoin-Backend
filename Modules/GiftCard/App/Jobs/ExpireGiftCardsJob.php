<?php

declare(strict_types=1);

namespace Modules\GiftCard\App\Jobs;

use App\Jobs\Concerns\TenantAwareJob;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Modules\GiftCard\App\Services\GiftCardExpiryService;

/**
 * Expires cards whose policy deadline has passed. Tenant-scoped so a single slow
 * tenant cannot starve the rest; dispatched per tenant by the module schedule.
 */
final class ExpireGiftCardsJob implements ShouldQueue
{
    use Dispatchable,InteractsWithQueue,Queueable,SerializesModels,TenantAwareJob;

    public function __construct(public readonly int $tenantId)
    {
        $this->onQueue((string) config('giftcard.queues.maintenance', 'maintenance'));
    }

    public function handle(GiftCardExpiryService $service): void
    {
        $service->expireDue($this->tenantId);
    }
}
