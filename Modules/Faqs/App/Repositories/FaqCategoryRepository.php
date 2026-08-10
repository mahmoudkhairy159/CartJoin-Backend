<?php

declare(strict_types=1);

namespace Modules\Faqs\App\Repositories;

use App\Contracts\Tenancy\TenantContextInterface;
use App\Support\AdminDropdown;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Database\Eloquent\Model;
use Modules\BaseModule\App\Repositories\CustomBaseRepository;
use Modules\Faqs\App\Models\FaqCategory;

class FaqCategoryRepository extends CustomBaseRepository
{
    public function __construct(
        Application $app,
        private readonly TenantContextInterface $tenantContext,
    ) {
        parent::__construct($app);
    }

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
     * Find a single FAQ category scoped to a specific tenant.
     *
     * A wrong tenant is indistinguishable from a missing record (404).
     */
    public function findOneByIdForTenant(int $id, int $tenantId, array $with = [], array $selected = [], array $withCount = []): Model
    {
        $tenantId = $this->tenantContext->id() ?? $tenantId;
        $query = $this->model->newQuery()
            ->where('id', $id)
            ->where('tenant_id', $tenantId);

        $this->applyQueryOptions($query, $with, $selected, $withCount);

        return $query->firstOrFail();
    }

    /**
     * Toggle the is_active status of a FAQ category.
     *
     * When $tenantId is provided (scoped guards), the lookup is tenant-scoped
     * so a cross-tenant toggle throws ModelNotFoundException (→ 404).
     * When null (Admin), the current unscoped behavior is preserved.
     */
    public function toggleIsActive(int $id, int $tenantId): bool
    {
        $category = $this->findOneByIdForTenant($id, $tenantId);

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
