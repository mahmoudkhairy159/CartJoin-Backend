<?php

declare(strict_types=1);

namespace Modules\Shipping\App\Contracts;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Modules\Order\App\Models\Order;
use Modules\Shipping\App\DTOs\FulfillmentContext;
use Modules\Shipping\App\Models\FulfillmentProjectionRetry;
use Modules\Shipping\App\Models\Shipment;
use Modules\Shipping\App\Models\ShipmentFulfillmentEvent;
use Modules\Shipping\App\Models\ShipmentFulfillmentManifest;

interface PackingManifestRepositoryInterface
{
    public function projection(Order $order): ?array;

    public function retryHistory(Order $order): array;

    public function retryByRequest(Order $order, string $key): ?FulfillmentProjectionRetry;

    public function recordRetry(Order $order, array $data): FulfillmentProjectionRetry;

    public function actor(FulfillmentContext $context): Model;

    public function order(FulfillmentContext $context, int $id, bool $lock = false): Order;

    public function lockTenant(int $tenantId): void;

    public function manifest(Order $order, bool $lock = false): ?ShipmentFulfillmentManifest;

    public function createManifest(Order $order): ShipmentFulfillmentManifest;

    public function items(Order $order, bool $lock = false): Collection;

    public function parcels(Order $order, bool $lock = false): Collection;

    public function parcelEvidence(int $tenantId, int $orderId, array $shipmentIds): Collection;

    public function allocations(Order $order): Collection;

    public function replaceAllocations(ShipmentFulfillmentManifest $manifest, array $rows): void;

    public function saveManifest(ShipmentFulfillmentManifest $manifest, array $data): void;

    public function record(ShipmentFulfillmentManifest $manifest, array $data): ShipmentFulfillmentEvent;

    public function eventByRequest(ShipmentFulfillmentManifest $manifest, string $key): ?ShipmentFulfillmentEvent;

    public function events(Order $order, ?int $beforeId = null): Collection;

    public function voidParcel(Shipment $shipment, string $reason): void;
}
