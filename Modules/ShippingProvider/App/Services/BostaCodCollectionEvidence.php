<?php

declare(strict_types=1);

namespace Modules\ShippingProvider\App\Services;

use Illuminate\Support\Facades\DB;
use Modules\Payment\App\Contracts\CodCollectionEvidenceInterface;
use Modules\ShippingProvider\App\Enums\BostaBookingStatus;

final class BostaCodCollectionEvidence implements CodCollectionEvidenceInterface
{
    public function assertForCodCapture(int $tenantId, int $currencyId, array $orderAmounts): void
    {
        foreach ($orderAmounts as $orderId => $expected) {
            $bookings = DB::table('bosta_bookings as booking')->join('shipments as shipment', function ($join): void {
                $join->on('shipment.id', '=', 'booking.shipment_id')->on('shipment.tenant_id', '=', 'booking.tenant_id');
            })->where('booking.tenant_id', $tenantId)->where('shipment.order_id', $orderId)
                ->whereNotIn('booking.status', [BostaBookingStatus::FAILED->value, BostaBookingStatus::CLOSED->value])
                ->get(['booking.id', 'booking.status', 'booking.cod_due', 'booking.is_test']);
            if ($bookings->isEmpty()) {
                continue;
            }
            if ($bookings->count() !== 1) {
                throw new \InvalidArgumentException(__('shippingprovider::bosta.collection-mismatch'));
            }
            $booking = $bookings->first();
            $collection = DB::table('bosta_booking_observations')->where('tenant_id', $tenantId)->where('bosta_booking_id', $booking->id)
                ->where('carrier_state', 45)->latest('occurred_at')->latest('id')->value('cod_collected');
            $currency = DB::table('currencies')->where('id', $currencyId)->value('code');
            if ((bool) $booking->is_test || (int) $booking->status !== BostaBookingStatus::BOOKED->value || $currency !== 'EGP'
                || $collection === null || bccomp((string) $collection, $expected, 2) !== 0
                || bccomp((string) $booking->cod_due, $expected, 2) !== 0) {
                throw new \InvalidArgumentException(__('shippingprovider::bosta.collection-mismatch'));
            }
        }
    }
}
