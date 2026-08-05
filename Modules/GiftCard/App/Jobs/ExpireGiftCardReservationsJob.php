<?php

declare(strict_types=1);

namespace Modules\GiftCard\App\Jobs;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Modules\GiftCard\App\Enums\GiftCardReservationStatus;
use Modules\GiftCard\App\Models\GiftCardReservation;
use Modules\GiftCard\App\Services\GiftCardReservationService;

final class ExpireGiftCardReservationsJob implements ShouldQueue
{
    use Dispatchable,InteractsWithQueue,Queueable,SerializesModels;

    public function __construct(public readonly ?int $tenantId = null)
    {
        $this->onQueue((string) config('giftcard.queues.maintenance', 'maintenance'));
    }

    public function handle(GiftCardReservationService $service): void
    {
        $tenantIds = $this->tenantId !== null ? collect([$this->tenantId]) : GiftCardReservation::query()->where('status', GiftCardReservationStatus::ACTIVE->value)->where('expires_at', '<=', now())->distinct()->pluck('tenant_id');
        foreach ($tenantIds as $tenantId) {
            $service->expireStale((int) $tenantId);
        }
    }
}
