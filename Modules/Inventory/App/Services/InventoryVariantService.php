<?php

declare(strict_types=1);

namespace Modules\Inventory\App\Services;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Modules\Inventory\App\Contracts\InventoryVariantRepositoryInterface;
use Modules\Inventory\App\Contracts\InventoryVariantServiceInterface;

class InventoryVariantService implements InventoryVariantServiceInterface
{
    public function __construct(
        private readonly InventoryVariantRepositoryInterface $repository,
    ) {}

    public function listForVendor(int $vendorId, int $tenantId, array $filters = [], int $perPage = 15): LengthAwarePaginator
    {
        return $this->repository->listForVendor($vendorId, $tenantId, $filters, $perPage);
    }
}
