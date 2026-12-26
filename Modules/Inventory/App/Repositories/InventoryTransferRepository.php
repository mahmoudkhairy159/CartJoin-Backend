<?php

declare(strict_types=1);

namespace Modules\Inventory\App\Repositories;

use Modules\BaseModule\App\Repositories\CustomBaseRepository;
use Modules\Inventory\App\Contracts\InventoryTransferRepositoryInterface;
use Modules\Inventory\App\Models\InventoryTransferRequest;
use Modules\Inventory\App\Repositories\Concerns\LocksInventoryTenant;
use Modules\Product\App\Models\ProductVariant;
use Modules\TenantAdmin\App\Models\TenantAdmin;

final class InventoryTransferRepository extends CustomBaseRepository implements InventoryTransferRepositoryInterface
{
    use LocksInventoryTenant;

    public function model(): string
    {
        return InventoryTransferRequest::class;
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

    public function eligibleActor(int $tenantId, int $actorId): TenantAdmin
    {
        return TenantAdmin::query()->where('tenant_id', $tenantId)
            ->where('branch_access_restricted', 0)->eligible()->findOrFail($actorId);
    }
}
