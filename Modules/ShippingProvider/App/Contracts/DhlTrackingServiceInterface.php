<?php

declare(strict_types=1);

namespace Modules\ShippingProvider\App\Contracts;

interface DhlTrackingServiceInterface
{
    public function trackingForLabel(int $tenantId, int $shipmentId, int $labelId): array;
}
