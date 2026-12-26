<?php

declare(strict_types=1);

namespace Modules\Loyalty\App\Services;

use App\Contracts\Tenancy\TenantContextInterface;
use App\Enums\Tenancy\Origin;
use App\Enums\Tenancy\Surface;
use Illuminate\Contracts\Container\Container;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\DB;
use Modules\Loyalty\App\Contracts\LoyaltyReservationRepositoryInterface;
use Modules\Order\App\Contracts\PhysicalHandoffReadInterface;

/** Called before account/reservation locks; keeps purchase locks until the outer commit. */
final class LoyaltyOrderHoldGuardService
{
    public function __construct(private readonly LoyaltyReservationRepositoryInterface $reservations,
        private readonly TenantContextInterface $context, private readonly Container $container) {}

    public function isProtected(int $tenantId, int $orderId): bool
    {
        if (DB::transactionLevel() < 1) {
            throw new \LogicException('Order hold checks need retained mutation locks.');
        }
        if ($this->context->check() && $this->context->id() !== $tenantId) {
            throw new ModelNotFoundException;
        }
        $read = function () use ($tenantId, $orderId): bool {
            if (! $this->reservations->lockAttachedOrder($tenantId, $orderId)) {
                // Orphaned legacy test/import holds cannot have an owned physical purchase.
                return false;
            }

            return $this->container->make(PhysicalHandoffReadInterface::class)->hasForOrder($tenantId, $orderId);
        };
        if ($this->context->check()) {
            return $read();
        }
        $tenant = $this->reservations->tenantForHold($tenantId);
        if ($tenant === null) {
            throw new ModelNotFoundException;
        }

        return $this->context->run($tenant, Surface::BACKGROUND_WORK, Origin::UNIT_OF_WORK, $read);
    }
}
