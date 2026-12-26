<?php

declare(strict_types=1);

namespace Modules\ShippingProvider\App\Repositories;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Modules\Order\App\Models\Order;
use Modules\ShippingProvider\App\Contracts\BostaCollectionRepositoryInterface;
use Modules\ShippingProvider\App\Enums\BostaBookingStatus;
use stdClass;

final class BostaCollectionRepository implements BostaCollectionRepositoryInterface
{
    /** @return Collection<int, stdClass> */
    public function openBookings(int $tenantId, int $orderId): Collection
    {
        return DB::table('bosta_bookings as booking')->join('shipments as shipment', function ($join): void {
            $join->on('shipment.id', '=', 'booking.shipment_id')->on('shipment.tenant_id', '=', 'booking.tenant_id');
        })->leftJoin('orders as purchase', function ($join): void {
            $join->on('purchase.id', '=', 'shipment.order_id')->on('purchase.tenant_id', '=', 'shipment.tenant_id');
        })->where('booking.tenant_id', $tenantId)->where('shipment.order_id', $orderId)
            ->whereNotIn('booking.status', [BostaBookingStatus::FAILED->value, BostaBookingStatus::CLOSED->value])
            ->limit(2)->get([
                'booking.id', 'booking.status', 'booking.cod_due', 'booking.is_test',
                'purchase.id as order_id', 'purchase.vendor_id as order_vendor_id', 'shipment.vendor_id as shipment_vendor_id',
                'shipment.voided_at',
            ]);
    }

    public function latestDelivery(int $tenantId, int $bookingId): ?stdClass
    {
        return DB::table('bosta_booking_observations')->where('tenant_id', $tenantId)
            ->where('bosta_booking_id', $bookingId)->where('carrier_state', 45)
            ->latest('occurred_at')->latest('id')->first();
    }

    public function currencyCode(?int $currencyId): ?string
    {
        return DB::table('currencies')->where('id', $currencyId)->value('code');
    }

    public function shipment(int $tenantId, int $shipmentId): ?stdClass
    {
        return DB::table('shipments')->where('tenant_id', $tenantId)->where('id', $shipmentId)
            ->first(['id', 'order_id', 'vendor_id', 'voided_at']);
    }

    public function statementOrder(int $tenantId, int $orderId, bool $lock): ?Order
    {
        return Order::where('tenant_id', $tenantId)->whereKey($orderId)
            ->when($lock, fn ($query) => $query->lockForUpdate())->first();
    }

    public function invoiceHasOtherOrders(Order $order): bool
    {
        return $order->invoice_id !== null && Order::where('tenant_id', $order->tenant_id)
            ->where('invoice_id', $order->invoice_id)->whereKeyNot($order->id)->exists();
    }
}
