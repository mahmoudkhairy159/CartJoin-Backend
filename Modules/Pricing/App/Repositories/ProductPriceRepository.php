<?php

declare(strict_types=1);

namespace Modules\Pricing\App\Repositories;

use Modules\BaseModule\App\Repositories\CustomBaseRepository;
use Modules\Pricing\App\Models\ProductPrice;

class ProductPriceRepository extends CustomBaseRepository
{
    public function model(): string
    {
        return ProductPrice::class;
    }

    /**
     * No file uploads on price rows.
     */
    public function fileFields(): array
    {
        return [];
    }

    /**
     * Count records matching filters (used for export estimation when wired).
     */
    public function countForExport(array $filters = []): int
    {
        if (! empty($filters)) {
            return $this->model->filter($filters)->count();
        }

        return $this->model->newQuery()->count();
    }
}
