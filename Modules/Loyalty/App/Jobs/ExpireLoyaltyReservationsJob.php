<?php

declare(strict_types=1);

namespace Modules\Loyalty\App\Jobs;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Modules\Loyalty\App\Enums\LoyaltyReservationStatus;
use Modules\Loyalty\App\Models\LoyaltyRedemptionReservation;
use Modules\Loyalty\App\Services\LoyaltyRedemptionService;

/**
 * Expire stale active reservations across tenants (or a single tenant when
 * dispatched explicitly). Bounded + idempotent; the service handles the
 * account-then-lot lock order and one terminal transition.
 */
final class ExpireLoyaltyReservationsJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public function __construct(public readonly ?int $tenantId = null)
    {
        $this->onQueue((string) config('loyalty.queues.expiry', 'maintenance'));
    }

    public function handle(LoyaltyRedemptionService $service): void
    {
        $tenantIds = $this->tenantId !== null
            ? collect([$this->tenantId])
            : LoyaltyRedemptionReservation::query()
                ->where('status', LoyaltyReservationStatus::ACTIVE->value)
                ->where('expires_at', '<=', now())
                ->distinct()
                ->pluck('tenant_id');

        foreach ($tenantIds as $tenantId) {
            $service->expireStaleReservations((int) $tenantId);
        }
    }
}
