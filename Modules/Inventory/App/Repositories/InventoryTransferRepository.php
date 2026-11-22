<?php

declare(strict_types=1);

namespace Modules\Inventory\App\Repositories;

use Illuminate\Support\Facades\DB;
use Modules\BaseModule\App\Repositories\CustomBaseRepository;
use Modules\Inventory\App\Models\InventoryTransferRequest;
use Modules\Product\App\Models\ProductVariant;

final class InventoryTransferRepository extends CustomBaseRepository
{
    public function model(): string
    {
        return InventoryTransferRequest::class;
    }

    public function lockTenant(int $tenantId): void
    {
        DB::table('tenants')->where('id', $tenantId)->lockForUpdate()->firstOrFail();
    }

    public function findByRequestKey(int $tenantId, string $requestKey): ?InventoryTransferRequest
    {
        return InventoryTransferRequest::query()->where('tenant_id', $tenantId)->where('request_key', $requestKey)->first();
    }

    public function requireVariant(int $tenantId, int $variantId): void
    {
        ProductVariant::query()->where('tenant_id', $tenantId)->findOrFail($variantId);
    }

    public function record(int $tenantId, string $requestKey, array $payload): InventoryTransferRequest
    {
        return InventoryTransferRequest::create(['tenant_id' => $tenantId, 'request_key' => $requestKey] + $payload);
    }
}
