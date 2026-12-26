<?php

declare(strict_types=1);

namespace Modules\Tax\App\Repositories;

use Modules\BaseModule\App\Repositories\CustomBaseRepository;
use Modules\Tax\App\Contracts\TaxRepositoryInterface;
use Modules\Tax\App\Models\Tax;

class TaxRepository extends CustomBaseRepository implements TaxRepositoryInterface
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
     * Toggle the is_active status of a tax.
     */
    public function toggleIsActive(int $id): bool
    {
        $tax = $this->model->findOrFail($id);

        return $tax->update(['is_active' => ! $tax->is_active]);
    }

    public function latestActive(int $tenantId): ?Tax
    {
        return Tax::query()
            ->where('tenant_id', $tenantId)
            ->where('is_active', true)
            ->orderByDesc('id')
            ->first();

    }
}
