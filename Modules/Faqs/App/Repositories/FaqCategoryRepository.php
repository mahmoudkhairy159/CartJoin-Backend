<?php

declare(strict_types=1);

namespace Modules\Faqs\App\Repositories;

use App\Contracts\Tenancy\TenantContextInterface;
use App\Support\AdminDropdown;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Modules\BaseModule\App\Repositories\CustomBaseRepository;
use Modules\Faqs\App\Contracts\FaqCategoryRepositoryInterface;
use Modules\Faqs\App\Models\FaqCategory;
use Modules\Faqs\App\Support\FaqContent;

class FaqCategoryRepository extends CustomBaseRepository implements FaqCategoryRepositoryInterface
{
    private const GENERAL_NAMES = ['en' => 'General', 'ar' => 'عام'];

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

    public function lockForWrite(int $id, ?int $tenantId): FaqCategory
    {
        return FaqCategory::withoutActiveScope()->whereKey($id)
            ->when($tenantId !== null, fn (Builder $query) => $query->where('tenant_id', $tenantId))
            ->lockForUpdate()
            ->firstOrFail();
    }

    public function generalForTenant(int $tenantId): FaqCategory
    {
        $categories = FaqCategory::withoutActiveScope()->where('tenant_id', $tenantId);
        $general = (clone $categories)->where('is_general', 1)->first();
        if ($general !== null) {
            return $this->ensureGeneralPublication($this->lockForWrite((int) $general->id, $tenantId));
        }

        // Serialize the first creation when no category row exists to lock.
        DB::table('tenants')->where('id', $tenantId)->lockForUpdate()->first();
        $general = (clone $categories)->where('is_general', 1)->lockForUpdate()->first();
        if ($general !== null) {
            return $this->ensureGeneralPublication($general);
        }

        return $categories->create([
            'tenant_id' => $tenantId,
            'is_active' => FaqCategory::IS_ACTIVE,
            'is_general' => 1,
            'sort_order' => min(2147483647, (int) $categories->max('sort_order') + 1),
            'en' => ['name' => self::GENERAL_NAMES['en']],
            'ar' => ['name' => self::GENERAL_NAMES['ar']],
        ]);
    }

    private function ensureGeneralPublication(FaqCategory $category): FaqCategory
    {
        $changes = ['is_active' => 1];
        foreach (FaqContent::translationStatus($category) as $locale => $complete) {
            if (! $complete) {
                $changes[$locale] = ['name' => self::GENERAL_NAMES[$locale]];
            }
        }

        $category->update($changes);

        return $category;
    }

    public function publicQuery(int $tenantId, array $filters = []): Builder
    {
        return $this->getAll($filters, with: ['translations'], sortBy: 'sort_order', sortDirection: 'asc')
            ->where('faq_categories.tenant_id', $tenantId)->active();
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

    public function isReferenced(int $categoryId): bool
    {
        return DB::table('faqs')->where('faq_category_id', $categoryId)->exists();
    }

    public function setPublication(FaqCategory $record, array $changes): void
    {
        $this->updateStoredModel($record, $changes);
    }
}
