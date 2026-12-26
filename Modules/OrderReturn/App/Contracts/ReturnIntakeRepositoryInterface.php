<?php

declare(strict_types=1);

namespace Modules\OrderReturn\App\Contracts;

use Illuminate\Support\Collection;
use Modules\Inventory\App\Models\InventoryLocation;
use Modules\Order\App\Models\Order;
use Modules\OrderReturn\App\Models\ReturnReceipt;
use Modules\OrderReturn\App\Models\ReturnRequest;
use Modules\OrderReturn\App\Models\ReturnShipment;

interface ReturnIntakeRepositoryInterface
{
    public function hasShipment(ReturnRequest $return): bool;

    public function hasReceipt(ReturnRequest $return): bool;

    public function receipt(ReturnRequest $return, string $requestId): ?ReturnReceipt;

    public function recordReceipt(ReturnRequest $return, ?ReturnShipment $shipment, array $attributes): void;

    public function pendingShipments(ReturnRequest $return): Collection;

    public function lockShipment(ReturnRequest $return, int $shipmentId): ReturnShipment;

    public function markMissing(ReturnShipment $shipment, int $actorId, string $reason): void;

    public function byAttachmentKey(ReturnRequest $return, string $key): ?ReturnShipment;

    public function byTracking(ReturnRequest $return, string $carrier, string $number): ?ReturnShipment;

    public function attach(ReturnRequest $return, array $attributes): ReturnShipment;

    public function confirmedLocations(Order $order, array $variantIds): Collection;

    public function lockActiveLocation(int $tenantId, int $locationId): ?InventoryLocation;
}
