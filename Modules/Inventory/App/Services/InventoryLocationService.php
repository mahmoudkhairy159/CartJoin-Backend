<?php

declare(strict_types=1);

namespace Modules\Inventory\App\Services;

use Modules\BaseModule\App\Repositories\CustomBaseRepository;
use Modules\BaseModule\App\Services\BaseService;
use Modules\Inventory\App\Contracts\InventoryLocationServiceInterface;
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
}
