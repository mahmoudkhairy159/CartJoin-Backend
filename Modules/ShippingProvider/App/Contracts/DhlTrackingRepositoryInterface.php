<?php

declare(strict_types=1);

namespace Modules\ShippingProvider\App\Contracts;

use Modules\ShippingProvider\App\Models\ShipmentLabel;
use Modules\ShippingProvider\App\Models\TenantShippingProvider;

interface DhlTrackingRepositoryInterface
{
    public function label(int $tenantId, int $shipmentId, int $labelId): ShipmentLabel;

    public function activeBinding(int $tenantId, int $providerId): TenantShippingProvider;
}
