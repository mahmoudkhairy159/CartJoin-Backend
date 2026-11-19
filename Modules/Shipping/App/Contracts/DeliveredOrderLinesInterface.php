<?php

declare(strict_types=1);

namespace Modules\Shipping\App\Contracts;

use Carbon\CarbonImmutable;

interface DeliveredOrderLinesInterface
{
    /**
     * Qualifying live delivery batches by frozen order line. A retained
     * manifest bars fallback to the mutable order or shipment status.
     *
     * @return array{has_manifest: bool, lines: array<int, list<array{quantity: int, delivered_at: CarbonImmutable}>>}
     */
    public function deliveredLines(int $tenantId, int $orderId): array;
}
