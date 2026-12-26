<?php

declare(strict_types=1);

namespace Modules\Shipping\App\Contracts;

use Carbon\CarbonImmutable;
use Modules\Shipping\App\Models\Shipment;
use Modules\Shipping\App\Models\ShipmentDeliveryException;

interface ShipmentDeliveryExceptionRepositoryInterface
{
    public function latest(Shipment $shipment): ?ShipmentDeliveryException;

    public function bySource(Shipment $shipment, string $key): ?ShipmentDeliveryException;

    public function byAcknowledgment(Shipment $shipment, string $key): ?ShipmentDeliveryException;

    public function record(Shipment $shipment, array $attributes): ShipmentDeliveryException;

    public function previousCommandHash(Shipment $shipment, string $key): ?string;

    public function recordCommand(Shipment $shipment, ShipmentDeliveryException $exception, array $attributes): void;

    public function clearThrough(Shipment $shipment, CarbonImmutable $at): void;

    public function assertAssignee(Shipment $shipment, int $assignee): void;

    public function updateException(ShipmentDeliveryException $exception, array $changes): void;
}
