<?php

declare(strict_types=1);

namespace Modules\ShippingProvider\App\Contracts;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Modules\BaseModule\App\Contracts\BaseServiceInterface;
use Modules\ShippingProvider\App\Models\ProviderRateQuote;

interface ProviderRateQuoteServiceInterface extends BaseServiceInterface
{
    public function listForTenant(int $tenantId, array $filters = []): LengthAwarePaginator;

    public function createForTenant(int $tenantId, array $data): ProviderRateQuote;

    public function findOneForTenant(int $tenantId, int $id): ProviderRateQuote;

    public function deleteForTenant(int $tenantId, int $id): void;

    public function shipmentCosts(int $tenantId, int $shipmentId, bool $includeStatementAmounts): array;
}
