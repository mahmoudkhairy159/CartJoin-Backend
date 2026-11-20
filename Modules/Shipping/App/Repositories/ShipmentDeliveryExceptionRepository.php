<?php

declare(strict_types=1);

namespace Modules\Shipping\App\Repositories;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Modules\Shipping\App\Models\Shipment;
use Modules\Shipping\App\Models\ShipmentDeliveryException;
use Prettus\Repository\Eloquent\BaseRepository;

final class ShipmentDeliveryExceptionRepository extends BaseRepository
{
    public function model(): string
    {
        return ShipmentDeliveryException::class;
    }

    public function latest(Shipment $shipment): ?ShipmentDeliveryException
    {
        return $this->forShipment($shipment)->latest('occurred_at')->latest('id')->first();
    }

    public function bySource(Shipment $shipment, string $key): ?ShipmentDeliveryException
    {
        return $this->forShipment($shipment)->where('source_key', $key)->first();
    }

    public function byAcknowledgment(Shipment $shipment, string $key): ?ShipmentDeliveryException
    {
        return $this->forShipment($shipment)->where('acknowledgment_key', $key)->first();
    }

    public function record(Shipment $shipment, array $attributes): ShipmentDeliveryException
    {
        return $this->model->newQuery()->create([...$attributes, 'tenant_id' => $shipment->tenant_id, 'shipment_id' => $shipment->id]);
    }

    public function clearThrough(Shipment $shipment, CarbonImmutable $at): void
    {
        $this->forShipment($shipment)->whereNull('cleared_at')->where('occurred_at', '<=', $at->format('Y-m-d H:i:s.v'))
            ->update(['cleared_at' => $at, 'updated_at' => now()]);
    }

    private function forShipment(Shipment $shipment): Builder
    {
        return $this->model->newQuery()->where('tenant_id', $shipment->tenant_id)->where('shipment_id', $shipment->id);
    }
}
