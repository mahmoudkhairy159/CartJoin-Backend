<?php

declare(strict_types=1);

namespace Modules\Inventory\App\Services;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Modules\AuditLog\App\Contracts\AuditLogServiceInterface;
use Modules\Inventory\App\Contracts\InventoryServiceInterface;
use Modules\Inventory\App\Contracts\InventoryTransferRepositoryInterface;
use Modules\Inventory\App\Contracts\InventoryTransferServiceInterface;
use Modules\Inventory\App\Models\InventoryTransferRequest;
use Modules\TenantAdmin\App\Models\TenantAdmin;

final readonly class InventoryTransferService implements InventoryTransferServiceInterface
{
    public function __construct(private InventoryServiceInterface $inventory, private InventoryTransferRepositoryInterface $repository, private AuditLogServiceInterface $audit) {}

    public function move(int $tenantId, array $input, Model $actor): InventoryTransferRequest
    {
        return DB::transaction(function () use ($tenantId, $input, $actor): InventoryTransferRequest {
            $this->repository->lockTenant($tenantId);
            abort_unless($actor instanceof TenantAdmin && (int) $actor->tenant_id === $tenantId, 404);
            $actor = $this->repository->eligibleActor($tenantId, (int) $actor->id);
            abort_unless($actor->hasPermission('inventory.transfers.create'), 403);
            $key = $input['idempotency_key'];
            $payload = ['variant_id' => (int) $input['variant_id'], 'from_location_id' => (int) $input['from_location_id'],
                'to_location_id' => (int) $input['to_location_id'], 'quantity' => (int) $input['quantity']];
            $existing = $this->repository->findByRequestKey($tenantId, $key);
            if ($existing !== null) {
                abort_unless($existing->only(array_keys($payload)) === $payload, 409, __('inventory::transfer.request_conflict'));

                return $existing;
            }

            $this->repository->requireVariant($tenantId, $payload['variant_id']);
            $this->inventory->getDefaultLocation($tenantId, $payload['to_location_id']);
            $this->inventory->transfer($payload['variant_id'], $payload['from_location_id'], $payload['to_location_id'], $payload['quantity'], $tenantId);
            $entry = $this->repository->record($tenantId, $key, $payload);
            $this->audit->recordTransactional($tenantId, 'inventory.stock_transferred', $entry, $payload, $actor);

            return $entry;
        }, 3);
    }
}
