<?php

declare(strict_types=1);

namespace Modules\ShippingProvider\App\Repositories;

use Modules\Shipping\App\Contracts\CarrierBookingEvidenceInterface;
use Modules\ShippingProvider\App\Models\ShipmentLabel;
use Prettus\Repository\Eloquent\BaseRepository;

final class CarrierBookingEvidenceRepository extends BaseRepository implements CarrierBookingEvidenceInterface
{
    public function model(): string
    {
        return ShipmentLabel::class;
    }

    public function hasBooking(int $tenantId, int $shipmentId): bool
    {
        return ShipmentLabel::query()->where('tenant_id', $tenantId)->where('shipment_id', $shipmentId)->exists();
    }
}
