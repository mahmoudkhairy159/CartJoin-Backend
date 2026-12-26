<?php

declare(strict_types=1);

namespace Modules\Shipping\App\Contracts;

use Illuminate\Support\Collection;
use Modules\Shipping\App\Enums\ShipmentEvidenceSource;
use Modules\Shipping\App\Models\Shipment;
use Modules\Shipping\App\Models\ShipmentFulfillmentEvidence;
use Modules\Tenant\App\Models\Tenant;

interface ShipmentEvidenceRepositoryInterface
{
    public function lockShipment(int $tenantId, int $shipmentId): Shipment;

    public function findSource(int $tenantId, ShipmentEvidenceSource $source, string $key): ?ShipmentFulfillmentEvidence;

    public function record(array $attributes): ShipmentFulfillmentEvidence;

    public function tenantForVerifiedShipment(Shipment $shipment): Tenant;

    public function physicalFacts(Shipment $shipment, bool $isTest): Collection;
}
