<?php

declare(strict_types=1);

namespace Modules\Vendor\App\Repositories;

use Modules\BaseModule\App\Repositories\CustomBaseRepository;
use Modules\Vendor\App\Models\Vendor;

class VendorRepository extends CustomBaseRepository
{
    public function model(): string
    {
        return Vendor::class;
    }

    /**
     * Opt out of the base repository's automatic file-field handling on
     * create/update; logo upload is handled explicitly in the service.
     */
    public function fileFields(): array
    {
        return [];
    }

    public function findBySlug(string $slug): ?Vendor
    {
        return $this->model->where('slug', $slug)->first();
    }

    public function getVendorsCountForExport(array $filters = []): int
    {
        $query = $this->model->newQuery();

        if (! empty($filters)) {
            $query = $this->filter($filters);
        }

        return $query->count();
    }

    public function toggleIsActive(int $id): bool
    {
        $vendor = $this->model->findOrFail($id);

        return $vendor->update(['is_active' => ! $vendor->is_active]);
    }
}
