<?php

declare(strict_types=1);

namespace Modules\Tax\App\Repositories;

use Modules\BaseModule\App\Repositories\CustomBaseRepository;
use Modules\Tax\App\Models\Tax;

class TaxRepository extends CustomBaseRepository
{
    public function model(): string
    {
        return Tax::class;
    }

    public function fileFields(): array
    {
        return [];
    }

    /**
     * Count records matching filters (used for export estimation).
     */
    public function countForExport(array $filters = []): int
    {
        return $this->model->newQuery()->filter($filters)->count();
    }

    /**
     * Toggle the is_active status of a tax.
     */
    public function toggleIsActive(int $id): bool
    {
        $tax = $this->model->findOrFail($id);

        return $tax->update(['is_active' => ! $tax->is_active]);
    }
}
