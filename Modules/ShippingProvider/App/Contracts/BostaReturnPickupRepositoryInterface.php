<?php

declare(strict_types=1);

namespace Modules\ShippingProvider\App\Contracts;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Modules\OrderReturn\App\Models\ReturnRequest;
use Modules\OrderReturn\App\Models\ReturnShipment;
use Modules\ShippingProvider\App\Models\BostaBooking;
use Modules\ShippingProvider\App\Models\BostaReturnPickup;
use Modules\Tenant\App\Models\Tenant;

interface BostaReturnPickupRepositoryInterface
{
    public function pickup(int $tenantId, int $pickupId): ?BostaReturnPickup;

    public function callbackTenant(int $tenantId): Tenant;

    public function returnRequest(int $tenantId, int $returnId): ReturnRequest;

    public function lockReturn(int $tenantId, int $orderId, int $returnId): ReturnRequest;

    public function hasShipment(ReturnRequest $return): bool;

    public function requestedQuantity(ReturnRequest $return): int;

    public function createShipment(ReturnRequest $return, string $tracking): ReturnShipment;

    public function savePickup(BostaReturnPickup $pickup, array $attributes): BostaReturnPickup;

    public function markUncertain(BostaReturnPickup $pickup): void;

    public function forReturn(int $tenantId, int $returnId, bool $lock = false): ?BostaReturnPickup;

    public function byReference(string $reference): BostaReturnPickup;

    public function outboundBookings(int $tenantId, int $orderId): Collection;

    public function observedOutboundDelivery(BostaBooking $booking): bool;

    public function hasMatchingOutboundBinding(BostaReturnPickup $pickup, int $providerId): bool;

    public function retainObservation(BostaReturnPickup $pickup, string $key, int $state, ?int $exception, CarbonImmutable $occurredAt): bool;

    public function latestObservation(BostaReturnPickup $pickup): ?object;

    public function work(array $eligibleTenants): Collection;
}
