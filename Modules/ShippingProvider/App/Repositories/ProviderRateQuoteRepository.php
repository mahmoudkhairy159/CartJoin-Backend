<?php

declare(strict_types=1);

namespace Modules\ShippingProvider\App\Repositories;

use Modules\BaseModule\App\Repositories\CustomBaseRepository;
use Modules\Shipping\App\Models\Shipment;
use Modules\ShippingProvider\App\Models\ProviderRateQuote;

class ProviderRateQuoteRepository extends CustomBaseRepository
{
    public function lockShipment(int $tenantId, int $shipmentId): void
    {
        Shipment::query()->where('tenant_id', $tenantId)->whereKey($shipmentId)->lockForUpdate()->firstOrFail();
    }

    public function model(): string
    {
        return ProviderRateQuote::class;
    }

    protected function fileFields(): array
    {
        return [];
    }
}
