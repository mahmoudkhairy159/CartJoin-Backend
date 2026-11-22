<?php

declare(strict_types=1);

namespace Modules\Inventory\App\Services;

use App\Contracts\Tenancy\TenantContextInterface;
use Illuminate\Support\Facades\DB;
use Modules\BaseModule\App\Repositories\CustomBaseRepository;
use Modules\BaseModule\App\Services\BaseService;
use Modules\Inventory\App\Contracts\InventoryLocationServiceInterface;
use Modules\Inventory\App\Exceptions\InventoryLocationRetained;
use Modules\Inventory\App\Repositories\InventoryLocationRepository;

class InventoryLocationService extends BaseService implements InventoryLocationServiceInterface
{
    public function __construct(
        private readonly InventoryLocationRepository $repository,
    ) {}

    protected function getRepository(): CustomBaseRepository
    {
        return $this->repository;
    }

    public function deleteOne(int $id): bool
    {
        return DB::transaction(function () use ($id): bool {
            $location = $this->repository->findOrFail($id);
            $tenantId = (int) $location->tenant_id;
            $context = app(TenantContextInterface::class)->id();
            abort_if($context !== null && $context !== $tenantId, 404);
            DB::table('tenants')->where('id', $tenantId)->lockForUpdate()->firstOrFail();
            if ($this->repository->hasHistory($tenantId, $id)) {
                throw new InventoryLocationRetained(__('inventory::transfer.location_retained'));
            }

            return parent::deleteOne($id);
        }, 3);
    }
}
