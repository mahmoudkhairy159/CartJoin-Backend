<?php

declare(strict_types=1);

namespace Modules\ShippingProvider\App\Contracts;

use Modules\ShippingProvider\App\Models\TenantShippingProvider;
use Modules\Shipping\App\Models\Shipment;

interface TestCarrierRepositoryInterface
{
    public function binding(int $tenantId, int $providerId, bool $enabled = true): ?TenantShippingProvider;

    public function providerId(): ?int;

    public function shipment(int $tenantId, int $shipmentId): Shipment;
}
