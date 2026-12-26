<?php

declare(strict_types=1);

namespace Modules\ShippingProvider\App\Repositories;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Modules\BaseModule\App\Repositories\CustomBaseRepository;
use Modules\OrderReturn\App\Contracts\ReturnPickupWorkReadInterface;
use Modules\OrderReturn\App\Models\ReturnRequest;
use Modules\OrderReturn\App\Models\ReturnShipment;
use Modules\ShippingProvider\App\Contracts\BostaReturnPickupRepositoryInterface;
use Modules\ShippingProvider\App\Enums\BostaBookingStatus;
use Modules\ShippingProvider\App\Models\BostaBooking;
use Modules\ShippingProvider\App\Models\BostaReturnPickup;
use Modules\Tenant\App\Models\Tenant;
use RuntimeException;

final class BostaReturnPickupRepository extends CustomBaseRepository implements ReturnPickupWorkReadInterface, BostaReturnPickupRepositoryInterface
{
    public function model(): string
    {
        return BostaReturnPickup::class;
    }

    public function pickup(int $tenantId, int $pickupId): ?BostaReturnPickup
    {
        return BostaReturnPickup::where('tenant_id', $tenantId)->whereKey($pickupId)->first();
    }

    public function callbackTenant(int $tenantId): Tenant
    {
        return Tenant::withoutActiveScope()->findOrFail($tenantId);
    }

    public function returnRequest(int $tenantId, int $returnId): ReturnRequest
    {
        return ReturnRequest::where('tenant_id', $tenantId)->findOrFail($returnId);
    }

    public function lockReturn(int $tenantId, int $orderId, int $returnId): ReturnRequest
    {
        return ReturnRequest::where('tenant_id', $tenantId)->where('order_id', $orderId)
            ->whereKey($returnId)->lockForUpdate()->firstOrFail();
    }

    public function hasShipment(ReturnRequest $return): bool
    {
        return $return->shipments()->exists();
    }

    public function requestedQuantity(ReturnRequest $return): int
    {
        return (int) $return->items()->sum('quantity_requested');
    }

    public function createShipment(ReturnRequest $return, string $tracking): ReturnShipment
    {
        $shipment = $return->shipments()->make(['carrier' => 'Bosta', 'tracking_number' => $tracking]);
        if (! $shipment->save()) {
            throw new RuntimeException('Bosta return shipment could not be saved.');
        }

        return $shipment;
    }

    public function savePickup(BostaReturnPickup $pickup, array $attributes): BostaReturnPickup
    {
        if (! $pickup->fill($attributes)->save()) {
            throw new RuntimeException('Bosta return pickup could not be saved.');
        }

        return $pickup;
    }

    public function markUncertain(BostaReturnPickup $pickup): void
    {
        BostaReturnPickup::where('tenant_id', $pickup->tenant_id)->whereKey($pickup->id)
            ->where('reference', $pickup->reference)
            ->whereIn('status', [BostaBookingStatus::QUEUED->value, BostaBookingStatus::SUBMITTING->value])
            ->increment('receipt_revision', 1, ['status' => BostaBookingStatus::REVIEW->value]);
    }

    public function hasUnresolvedPickup(int $tenantId, int $returnId): bool
    {
        return $this->forReturn($tenantId, $returnId)?->hasUnresolvedPickup() ?? false;
    }

    public function forReturn(int $tenantId, int $returnId, bool $lock = false): ?BostaReturnPickup
    {
        return BostaReturnPickup::where('tenant_id', $tenantId)->where('return_id', $returnId)
            ->when($lock, fn ($query) => $query->lockForUpdate())->first();
    }

    public function publicSummary(int $tenantId, int $returnId): ?array
    {
        $pickup = $this->forReturn($tenantId, $returnId);
        if ($pickup === null) {
            return null;
        }
        $observation = $this->latestObservation($pickup);

        return [
            'status' => $pickup->status === BostaBookingStatus::BOOKED
                && (int) ($observation?->carrier_state ?? 0) === BostaReturnPickup::CARRIER_CANCELLED
                ? BostaBookingStatus::REVIEW->wireName()
                : $pickup->status->wireName(),
            'tracking_number' => $pickup->status === BostaBookingStatus::BOOKED ? $pickup->tracking_number : null,
            'observed_at' => $observation?->occurred_at,
            'blocks_manual_attachment' => $pickup->hasUnresolvedPickup(),
        ];
    }

    public function byReference(string $reference): BostaReturnPickup
    {
        return BostaReturnPickup::where('reference', $reference)->firstOrFail();
    }

    /** @return Collection<int, BostaBooking> */
    public function outboundBookings(int $tenantId, int $orderId): Collection
    {
        $shipmentIds = DB::table('shipments')->where('tenant_id', $tenantId)->where('order_id', $orderId)
            ->whereNull('voided_at')->select('id');

        return BostaBooking::where('tenant_id', $tenantId)->whereIn('shipment_id', $shipmentIds)
            ->where('status', BostaBookingStatus::BOOKED)->where('is_test', 0)->limit(2)->get();
    }

    public function observedOutboundDelivery(BostaBooking $booking): bool
    {
        return ! $booking->is_test && DB::table('bosta_booking_observations')->where('tenant_id', $booking->tenant_id)
            ->where('bosta_booking_id', $booking->id)->where('carrier_state', 45)->where('corroborated', 1)->exists();
    }

    public function hasMatchingOutboundBinding(BostaReturnPickup $pickup, int $providerId): bool
    {
        $shipmentIds = DB::table('shipments')->where('tenant_id', $pickup->tenant_id)
            ->where('order_id', $pickup->order_id)->select('id');

        return BostaBooking::where('tenant_id', $pickup->tenant_id)->whereKey($pickup->outbound_booking_id)
            ->where('binding_id', $pickup->binding_id)->where('provider_id', $providerId)
            ->where('is_test', 0)->whereIn('shipment_id', $shipmentIds)->exists();
    }

    public function retainObservation(BostaReturnPickup $pickup, string $key, int $state, ?int $exception, CarbonImmutable $occurredAt): bool
    {
        return DB::table('bosta_return_pickup_events')->insertOrIgnore([
            'tenant_id' => $pickup->tenant_id, 'bosta_return_pickup_id' => $pickup->id, 'event_key' => $key,
            'carrier_state' => $state, 'exception_code' => $exception, 'recorded_at' => now(),
            'occurred_at' => $occurredAt->format('Y-m-d H:i:s.v'),
        ]) === 1;
    }

    public function latestObservation(BostaReturnPickup $pickup): ?object
    {
        return DB::table('bosta_return_pickup_events')->where('tenant_id', $pickup->tenant_id)
            ->where('bosta_return_pickup_id', $pickup->id)->latest('occurred_at')->latest('id')->first();
    }

    public function work(array $eligibleTenants): Collection
    {
        return BostaReturnPickup::where(function ($query) use ($eligibleTenants): void {
            $query->where(fn ($queued) => $queued->where('status', BostaBookingStatus::QUEUED)->whereIn('tenant_id', $eligibleTenants))
                ->orWhere(fn ($stalled) => $stalled->where('status', BostaBookingStatus::SUBMITTING)->where('updated_at', '<', now()->subMinutes(5)));
        })
            ->oldest('updated_at')->limit(50)->get();
    }
}
