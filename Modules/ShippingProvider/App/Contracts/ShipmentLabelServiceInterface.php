<?php

declare(strict_types=1);

namespace Modules\ShippingProvider\App\Contracts;

use Illuminate\Support\Collection;
use Modules\BaseModule\App\Contracts\BaseServiceInterface;
use Modules\ShippingProvider\App\Models\ShipmentLabel;

interface ShipmentLabelServiceInterface extends BaseServiceInterface
{
    public function listForShipment(int $tenantId, int $shipmentId): Collection;

    public function createForShipment(int $tenantId, int $shipmentId, array $data): ShipmentLabel;

    public function findOneForTenant(int $tenantId, int $id): ShipmentLabel;
}
