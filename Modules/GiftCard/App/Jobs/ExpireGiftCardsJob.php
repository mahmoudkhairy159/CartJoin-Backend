<?php

declare(strict_types=1);

namespace Modules\GiftCard\App\Jobs;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Modules\GiftCard\App\Enums\GiftCardStatus;
use Modules\GiftCard\App\Models\GiftCard;
use Modules\GiftCard\App\Services\GiftCardExpiryService;

/**
 * Expires cards whose policy deadline has passed. Tenant-scoped so a single slow
 * tenant cannot starve the rest; dispatched per tenant by the module schedule.
 */
final class ExpireGiftCardsJob implements ShouldQueue
{
    use Dispatchable,InteractsWithQueue,Queueable,SerializesModels;

    public function __construct(public readonly ?int $tenantId = null)
    {
        $this->onQueue((string) config('giftcard.queues.maintenance', 'maintenance'));
    }

    public function handle(GiftCardExpiryService $service): void
    {
        $tenantIds = $this->tenantId !== null
            ? collect([$this->tenantId])
            : GiftCard::query()
                ->whereIn('lifecycle_status', [GiftCardStatus::ACTIVE->value, GiftCardStatus::DEPLETED->value, GiftCardStatus::SUSPENDED->value])
                ->whereNotNull('expires_at')
                ->where('expires_at', '<=', now())
                ->distinct()
                ->pluck('tenant_id');

        foreach ($tenantIds as $tenantId) {
            $service->expireDue((int) $tenantId);
        }
    }
}
