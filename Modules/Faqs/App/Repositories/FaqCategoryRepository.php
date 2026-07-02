<?php

declare(strict_types=1);

namespace Modules\Faqs\App\Repositories;

use App\Support\AdminDropdown;
use Modules\BaseModule\App\Repositories\CustomBaseRepository;
use Modules\Faqs\App\Models\FaqCategory;

class FaqCategoryRepository extends CustomBaseRepository
{
    public function model(): string
    {
        return FaqCategory::class;
    }

    public function fileFields(): array
    {
        return [];
    }

    public function countForExport(array $filters = []): int
    {
        return $this->model->newQuery()->filter($filters)->count();
    }

    /**
     * Toggle the is_active status of a FAQ category.
     */
    public function toggleIsActive(int $id): bool
    {
        $category = $this->model->findOrFail($id);

        return $category->update(['is_active' => ! $category->is_active]);
    }

    /**
     * Resolve a lightweight dropdown list (id/name) of active FAQ categories.
     */
    public function listForDropdown(array $filters = [], ?int $perPage = null)
    {
        return AdminDropdown::resolve(
            $this->model
                ->select('faq_categories.id', 'is_active', 'sort_order', 'created_at')
                ->active()
                ->filter($filters)
                ->orderBy('sort_order', 'asc'),
            $perPage
        );
    }
}
