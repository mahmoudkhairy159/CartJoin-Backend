<?php

declare(strict_types=1);

namespace Modules\ShippingProvider\App\Services;

use Modules\Payment\App\Contracts\CodCollectionEvidenceInterface;
use Modules\ShippingProvider\App\Contracts\BostaCollectionRepositoryInterface;
use Modules\ShippingProvider\App\Enums\BostaBookingStatus;

final readonly class BostaCodCollectionEvidence implements CodCollectionEvidenceInterface
{
    public function __construct(private BostaCollectionRepositoryInterface $collections) {}

    public function assertForCodCapture(int $tenantId, int $currencyId, array $orderAmounts): void
    {
        foreach ($orderAmounts as $orderId => $expected) {
            $bookings = $this->collections->openBookings($tenantId, (int) $orderId);
            if ($bookings->isEmpty()) {
                continue;
            }
            if ($bookings->count() !== 1) {
                throw new \InvalidArgumentException(__('shippingprovider::bosta.collection-mismatch'));
            }
            $booking = $bookings->first();
            $delivery = $this->collections->latestDelivery($tenantId, (int) $booking->id);
            $currency = $this->collections->currencyCode($currencyId);
            if ($booking->order_id === null || $booking->voided_at !== null
                || (int) $booking->order_vendor_id !== (int) $booking->shipment_vendor_id
                || (bool) $booking->is_test || (int) $booking->status !== BostaBookingStatus::BOOKED->value || $currency !== 'EGP'
                || ! $delivery?->corroborated || $delivery->cod_collected === null
                || bccomp((string) $delivery->cod_collected, $expected, 2) !== 0
                || bccomp((string) $booking->cod_due, $expected, 2) !== 0) {
                throw new \InvalidArgumentException(__('shippingprovider::bosta.collection-mismatch'));
            }
        }
    }
}
