<?php

declare(strict_types=1);

namespace Modules\Inventory\App\Contracts;

use Modules\Inventory\App\Models\InventoryTransferRequest;
use Modules\TenantAdmin\App\Models\TenantAdmin;

interface InventoryTransferRepositoryInterface
{
    public function lockTenant(int $tenantId): void;

    public function findByRequestKey(int $tenantId, string $requestKey): ?InventoryTransferRequest;

    public function requireVariant(int $tenantId, int $variantId): void;

    public function record(int $tenantId, string $requestKey, array $payload): InventoryTransferRequest;

    public function eligibleActor(int $tenantId, int $actorId): TenantAdmin;
}
