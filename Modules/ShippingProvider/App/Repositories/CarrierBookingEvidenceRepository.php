<?php

declare(strict_types=1);

namespace Modules\ShippingProvider\App\Repositories;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Modules\Order\App\Contracts\CarrierBookingHoldInterface;
use Modules\Shipping\App\Contracts\CarrierBookingEvidenceInterface;
use Modules\Shipping\App\Contracts\CarrierBookingProvenanceInterface;
use Modules\Shipping\App\Contracts\CarrierLiveBookingReadInterface;
use Modules\ShippingProvider\App\Enums\BostaBookingStatus;
use Modules\ShippingProvider\App\Models\BostaBooking;
use Modules\ShippingProvider\App\Models\ShipmentLabel;
use Prettus\Repository\Eloquent\BaseRepository;

final class CarrierBookingEvidenceRepository extends BaseRepository implements CarrierBookingEvidenceInterface, CarrierBookingHoldInterface, CarrierBookingProvenanceInterface, CarrierLiveBookingReadInterface
{
    public function model(): string
    {
        return ShipmentLabel::class;
    }

    public function hasTestBooking(int $tenantId, int $shipmentId): bool
    {
        return BostaBooking::query()->where('tenant_id', $tenantId)->where('shipment_id', $shipmentId)
            ->where('is_test', 1)->where('status', BostaBookingStatus::BOOKED->value)->exists()
            || ShipmentLabel::query()->where('tenant_id', $tenantId)->where('shipment_id', $shipmentId)
                ->where('label_path', 'like', 'shipping-test-labels/%')->exists();
    }

    public function hasBooking(int $tenantId, int $shipmentId): bool
    {
        return $this->forShipment($tenantId, $shipmentId)
            || ShipmentLabel::query()->where('tenant_id', $tenantId)->where('shipment_id', $shipmentId)->exists();
    }

    public function forShipment(int $tenantId, int $shipmentId): bool
    {
        return BostaBooking::query()->where('tenant_id', $tenantId)->where('shipment_id', $shipmentId)
            ->whereNotIn('status', [BostaBookingStatus::FAILED->value, BostaBookingStatus::CLOSED->value])->exists();
    }

    public function forOrder(int $tenantId, int $orderId): bool
    {
        return $this->activeOrderBookings($tenantId)->where('shipment.order_id', $orderId)->exists();
    }

    public function ordersWithBooking(int $tenantId, array $orderIds): array
    {
        return $this->activeOrderBookings($tenantId)->whereIn('shipment.order_id', $orderIds)
            ->distinct()->pluck('shipment.order_id')->map(static fn ($id): int => (int) $id)->all();
    }

    private function activeOrderBookings(int $tenantId): Builder
    {
        return DB::table('bosta_bookings as booking')->join('shipments as shipment', function ($join): void {
            $join->on('shipment.id', '=', 'booking.shipment_id')->on('shipment.tenant_id', '=', 'booking.tenant_id');
        })->where('booking.tenant_id', $tenantId)
            ->whereNotIn('booking.status', [BostaBookingStatus::FAILED->value, BostaBookingStatus::CLOSED->value]);
    }
}
