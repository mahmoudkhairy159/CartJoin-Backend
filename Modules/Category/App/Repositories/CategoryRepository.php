<?php

declare(strict_types=1);

namespace Modules\Category\App\Repositories;

use App\Support\AdminDropdown;
use App\Support\ApiPagination;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Modules\BaseModule\App\Repositories\CustomBaseRepository;
use Modules\Category\App\Contracts\CategoryRepositoryInterface;
use Modules\Category\App\Models\Category;

class CategoryRepository extends CustomBaseRepository implements CategoryRepositoryInterface
{
    /**
     * Relations every category payload needs so surface resources can always
     * render a readable parent (and the row's own translated name): merged
     * into every fetch this repository performs, on top of whatever the
     * caller passes — a controller forgetting the parent load must never
     * silently degrade the API's `parent`/`parent_name` fields to nothing.
     */
    private const REQUIRED_WITH = ['translations', 'parent.translations'];

    public function model(): string
    {
        return Category::class;
    }

    private function mergeRequiredWith(array $with): array
    {
        return array_values(array_unique(array_merge(self::REQUIRED_WITH, $with)));
    }

    public function getAll(
        array $filters = [],
        array $with = [],
        array $selected = [],
        ?string $sortBy = null,
        string $sortDirection = 'desc',
        array $withCount = []
    ): Builder {
        return parent::getAll($filters, $this->mergeRequiredWith($with), $selected, $sortBy, $sortDirection, $withCount);
    }

    public function getOneById(int $id, array $with = [], array $selected = [], array $withCount = []): ?Model
    {
        return parent::getOneById($id, $this->mergeRequiredWith($with), $selected, $withCount);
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
     * Find a single category scoped to a specific tenant.
     *
     * A wrong tenant is indistinguishable from a missing record (404).
     */
    public function findOneByIdForTenant(int $id, int $tenantId, array $with = [], array $selected = [], array $withCount = []): Model
    {
        $query = $this->model->newQuery()
            ->where('id', $id)
            ->where('tenant_id', $tenantId);

        $this->applyQueryOptions($query, $this->mergeRequiredWith($with), $selected, $withCount);

        return $query->firstOrFail();
    }

    /**
     * Toggle the is_active status of a category.
     *
     * When $tenantId is provided (scoped guards), the lookup is tenant-scoped
     * so a cross-tenant toggle throws ModelNotFoundException (→ 404).
     * When null (Admin), the current unscoped behavior is preserved.
     */
    public function toggleIsActive(int $id, ?int $tenantId = null): bool
    {
        $category = $tenantId !== null
            ? $this->findOneByIdForTenant($id, $tenantId)
            : $this->model->findOrFail($id);

        return $category->update(['is_active' => ! $category->is_active]);
    }

    /**
     * Resolve a lightweight dropdown list (id/name) of active categories.
     *
     * Eager-loads translations so the dropdown resource can access $name
     * without N+1. Selects a superset of columns needed by both Admin and
     * Tenant dropdown resources.
     */
    public function listForDropdown(array $filters = [], ?int $perPage = null): LengthAwarePaginator
    {
        return AdminDropdown::resolve(
            $this->model
                ->select('categories.id', 'tenant_id', 'image', 'icon', 'sort_order', 'is_active', 'created_at')
                ->active()
                ->with('translations')
                ->filter($filters)
                ->orderBy('sort_order', 'asc'),
            $perPage
        );
    }

    /**
     * Read one level of the category hierarchy.
     */
    public function getTree(int $tenantId, bool $activeOnly = true, ?int $parentId = null, int $perPage = 20): LengthAwarePaginator
    {
        if ($parentId !== null) {
            $this->model->newQuery()->where('tenant_id', $tenantId)
                ->when($activeOnly, fn ($query) => $query->active())->findOrFail($parentId);
        }

        return $this->model
            ->where('tenant_id', $tenantId)
            ->where('parent_id', $parentId)
            ->when($activeOnly, fn ($q) => $q->active())
            ->with('translations')
            ->withCount(['children' => fn ($query) => $query->where('tenant_id', $tenantId)
                ->when($activeOnly, fn ($children) => $children->active())])
            ->orderBy('sort_order', 'asc')
            ->orderBy('id')
            ->paginate(ApiPagination::limit($perPage, 20));
    }
}
