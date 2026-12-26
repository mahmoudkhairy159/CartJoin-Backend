<?php

declare(strict_types=1);

namespace Modules\Brand\App\Repositories;

use Modules\BaseModule\App\Repositories\CustomBaseRepository;
use Modules\Brand\App\Contracts\BrandRepositoryInterface;
use Modules\Brand\App\Models\Brand;

class BrandRepository extends CustomBaseRepository implements BrandRepositoryInterface
{
    public function model(): string
    {
        return Brand::class;
    }

    /**
     * Map of [ requestInputName => modelAttributeName ] for file uploads.
     * Brand accepts a single logo image upload.
     */
    public function fileFields(): array
    {
        return ['image' => 'image'];
    }

    public function countForExport(array $filters = []): int
    {
        return $this->model->newQuery()->filter($filters)->count();
    }

    /**
     * Toggle the is_active status of a brand.
     */
    public function toggleIsActive(int $id): bool
    {
        $brand = $this->model->findOrFail($id);

        return $brand->update(['is_active' => ! $brand->is_active]);
    }
}
