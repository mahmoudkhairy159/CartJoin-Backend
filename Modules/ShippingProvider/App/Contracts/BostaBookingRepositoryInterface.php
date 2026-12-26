<?php

declare(strict_types=1);

namespace Modules\ShippingProvider\App\Contracts;

use Illuminate\Database\Eloquent\Collection;
use Modules\Order\App\Models\Order;
use Modules\ShippingProvider\App\Models\BostaBooking;
use Modules\ShippingProvider\App\Models\TenantShippingProvider;
use Modules\Shipping\App\Models\Shipment;
use Modules\TenantAdmin\App\Models\TenantAdmin;
use Modules\Tenant\App\Models\Tenant;

interface BostaBookingRepositoryInterface
{
    public function booking(int $tenantId, int $shipmentId, bool $lock = false): ?BostaBooking;

    public function forJob(int $id): ?BostaBooking;

    public function activeTenant(int $tenantId): Tenant;

    public function bookingActor(int $tenantId, int $actorId): ?TenantAdmin;

    public function singleOrderInvoice(Order $order): bool;

    public function saveBooking(BostaBooking $booking, array $attributes): BostaBooking;

    public function reloadBooking(BostaBooking $booking): BostaBooking;

    public function attachTracking(Shipment $shipment, string $tracking): void;

    public function reviewStalledSubmission(BostaBooking $booking): void;

    public function failSubmission(BostaBooking $booking, bool $claimed): void;

    public function claimWaybill(BostaBooking $booking): bool;

    public function lockWaybillClaim(BostaBooking $booking): ?BostaBooking;

    public function byReference(string $reference): BostaBooking;

    public function binding(int $tenantId, ?int $bindingId = null, bool $lock = false): TenantShippingProvider;

    public function lockActiveProvider(int $providerId): void;

    public function storeObservation(BostaBooking $booking, string $key, array $data): bool;

    public function latestObservation(BostaBooking $booking): ?object;

    public function recordVerifiedCollection(BostaBooking $booking, string $key, string $amount): void;

    public function work(array $eligibleTenants, bool $testMode): Collection;
}
