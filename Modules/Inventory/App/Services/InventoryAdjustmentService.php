<?php

declare(strict_types=1);

namespace Modules\Inventory\App\Services;

use App\Support\ApiPagination;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Modules\Inventory\App\Contracts\InventoryAdjustmentRepositoryInterface;
use Modules\Inventory\App\Contracts\InventoryAdjustmentServiceInterface;
use Modules\Inventory\App\Contracts\InventoryServiceInterface;
use Modules\Inventory\App\Models\InventoryAdjustment;
use Modules\TenantAdmin\App\Models\TenantAdmin;
use Modules\Vendor\App\Contracts\VendorFulfillmentInterface;
use Modules\VendorAdmin\App\Models\VendorAdmin;

final readonly class InventoryAdjustmentService implements InventoryAdjustmentServiceInterface
{
    public function __construct(
        private InventoryAdjustmentRepositoryInterface $repository,
        private InventoryServiceInterface $inventory,
        private VendorFulfillmentInterface $fulfillment,
    ) {}

    public function listForTenant(int $tenantId, array $query): LengthAwarePaginator
    {
        return $this->repository->listForTenant(
            $tenantId,
            Arr::only($query, ['search', 'status', 'locationId', 'dateRange']),
            ApiPagination::limit($query['perPage'] ?? null),
            (int) ($query['page'] ?? 1),
        );
    }

    public function findForTenant(int $tenantId, int $id): InventoryAdjustment
    {
        return $this->repository->findForTenant($tenantId, $id);
    }

    public function unavailableTenantVariantLines(int $tenantId, array $variantIds): array
    {
        if ($variantIds === []) {
            return [];
        }

        $owned = $this->repository->tenantVariantIds($tenantId, $variantIds);

        return array_keys(array_diff($variantIds, $owned));
    }

    public function storeForTenant(int $tenantId, TenantAdmin $actor, array $data): ?InventoryAdjustment
    {
        abort_unless((int) $actor->tenant_id === $tenantId, 404);
        abort_if($actor->branch_access_restricted, 403);

        return $this->store($tenantId, $actor, $data);
    }

    public function listForVendor(int $tenantId, int $vendorId, array $query): LengthAwarePaginator
    {
        return $this->repository->listForVendor(
            $tenantId, $vendorId,
            Arr::only($query, ['search', 'status', 'locationId', 'dateRange']),
            ApiPagination::limit($query['per_page'] ?? $query['perPage'] ?? null),
            (int) ($query['page'] ?? 1),
        );
    }

    public function storeForVendor(int $tenantId, VendorAdmin $actor, array $data): ?InventoryAdjustment
    {
        return $this->store($tenantId, $actor, $data);
    }

    private function store(int $tenantId, TenantAdmin|VendorAdmin $actor, array $data): ?InventoryAdjustment
    {
        $vendorId = $actor instanceof VendorAdmin ? (int) $actor->vendor_id : null;

        return DB::transaction(function () use ($tenantId, $vendorId, $actor, $data) {
            if (! $this->repository->lockVariants($tenantId, $vendorId, array_column($data['items'], 'variant_id'))) {
                return null;
            }

            $location = $vendorId !== null && $this->fulfillment->hasBranchRestrictions($tenantId, $vendorId)
                ? $this->repository->stockLocationForVendor($tenantId, $vendorId)
                : $this->inventory->getDefaultLocation($tenantId);
            $adjustment = $this->repository->createWithItems([
                'tenant_id' => $tenantId,
                'location_id' => $location->id,
                'reason' => $data['reason'],
                'notes' => $data['notes'] ?? null,
                'created_by_id' => $actor->id,
                'created_by_type' => $actor->getMorphClass(),
            ], $data['items']);
            $this->inventory->applyAdjustment($adjustment);

            // applyAdjustment updates a separate, locked model. Read the persisted status and quantities.
            return $vendorId === null
                ? $this->repository->findForTenant($tenantId, $adjustment->id)
                : $this->repository->appliedForVendor($tenantId, $vendorId, $adjustment->id);
        });
    }
}
