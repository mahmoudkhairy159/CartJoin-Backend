<?php

declare(strict_types=1);

namespace Modules\Category\App\Repositories;

use App\Support\AdminDropdown;
use Modules\BaseModule\App\Repositories\CustomBaseRepository;
use Modules\Category\App\Models\Category;

class CategoryRepository extends CustomBaseRepository
{
    public function model(): string
    {
        return Category::class;
    }

    /**
     * Map request file inputs to model attributes so the base repository
     * can resolve uploads automatically inside createOne/updateOne.
     */
    public function fileFields(): array
    {
        return [
            'image' => 'image',
            'icon' => 'icon',
        ];
    }

    /**
     * Count rows matching the given filters (used to short-circuit exports).
     */
    public function countForExport(array $filters = []): int
    {
        return $this->model->newQuery()->filter($filters)->count();
    }

    /**
     * Toggle the is_active status of a category.
     */
    public function toggleIsActive(int $id): bool
    {
        $category = $this->model->findOrFail($id);

        return $category->update(['is_active' => ! $category->is_active]);
    }

    /**
     * Resolve a lightweight dropdown list (id/name) of active categories.
     */
    public function listForDropdown(array $filters = [], ?int $perPage = null)
    {
        return AdminDropdown::resolve(
            $this->model
                ->select('categories.id', 'image', 'icon', 'sort_order', 'is_active', 'created_at')
                ->active()
                ->filter($filters)
                ->orderBy('sort_order', 'asc'),
            $perPage
        );
    }

    /**
     * Build a nested tree (root categories with eager-loaded descendants, any depth) for a tenant.
     * Adjacency-list traversal via recursive eager loading.
     */
    public function getTree(int $tenantId, bool $activeOnly = true)
    {
        $childrenRelation = $activeOnly ? 'activeChildrenRecursive' : 'childrenRecursive';

        return $this->model
            ->where('tenant_id', $tenantId)
            ->whereNull('parent_id')
            ->when($activeOnly, fn ($q) => $q->active())
            ->with(['translations', $childrenRelation])
            ->orderBy('sort_order', 'asc')
            ->get();
    }
}
