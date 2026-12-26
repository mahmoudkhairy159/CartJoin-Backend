<?php

declare(strict_types=1);

namespace Modules\ShippingProvider\App\Contracts;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Modules\ShippingProvider\App\Models\ProviderRateQuote;
use Modules\Shipping\App\Models\Shipment;

interface ProviderRateQuoteRepositoryInterface
{
    public function listForTenant(int $tenantId, array $filters): LengthAwarePaginator;

    public function createForTenant(int $tenantId, array $data): ProviderRateQuote;

    public function findOneForTenant(int $tenantId, int $id): ProviderRateQuote;

    public function deleteForTenant(int $tenantId, int $id): void;

    public function lockShipment(int $tenantId, int $shipmentId): void;

    public function shipmentCostQuotes(int $tenantId, int $shipmentId): Collection;

    public function bostaStatementTotals(int $tenantId, int $shipmentId): Collection;

    public function shipmentForCosts(int $tenantId, int $shipmentId): Shipment;
}
