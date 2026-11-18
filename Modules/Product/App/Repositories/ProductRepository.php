<?php

declare(strict_types=1);

namespace Modules\Product\App\Repositories;

use App\Support\AdminDropdown;
use Illuminate\Database\Eloquent\Builder;
use Modules\BaseModule\App\Repositories\CustomBaseRepository;
use Modules\Product\App\Models\Product;

class ProductRepository extends CustomBaseRepository
{
    public function reviewQuery(): Builder
    {
        return $this->applyTenantPredicate($this->model->newQuery());
    }

    public function model(): string
    {
        return Product::class;
    }

    /**
     * Map request file inputs to model attributes so the base repository
     * can resolve uploads automatically inside createOne/updateOne.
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
     * Resolve a lightweight dropdown list of products.
     */
    public function listForDropdown(array $filters = [], ?int $perPage = null)
    {
        return AdminDropdown::resolve(
            $this->model
                ->select('products.id', 'image', 'sku', 'sort_order', 'is_featured', 'created_at')
                ->filter($filters)
                ->orderBy('sort_order', 'asc'),
            $perPage
        );
    }

    /**
     * True if the given SKU is already used within the tenant.
     */
    public function skuExistsInTenant(string $sku, int $tenantId, ?int $ignoreId = null): bool
    {
        return $this->model
            ->where('tenant_id', $tenantId)
            ->where('sku', $sku)
            ->when($ignoreId, fn ($q) => $q->where('id', '!=', $ignoreId))
            ->exists();
    }

    /**
     * Find a unique slug within the tenant by appending a numeric suffix on collisions.
     */
    public function uniqueSlugForTenant(string $slug, int $tenantId, ?int $ignoreId = null): string
    {
        $base = $slug;
        $counter = 1;

        while ($this->slugExistsInTenant($slug, $tenantId, $ignoreId)) {
            $counter++;
            $slug = $base.'-'.$counter;
        }

        return $slug;
    }

    protected function slugExistsInTenant(string $slug, int $tenantId, ?int $ignoreId): bool
    {
        return $this->model
            ->where('tenant_id', $tenantId)
            ->where(function ($q) use ($slug) {
                $q->where('slug', $slug)
                    ->orWhereHas('translations', fn ($t) => $t->where('slug', $slug));
            })
            ->when($ignoreId, fn ($q) => $q->where('id', '!=', $ignoreId))
            ->exists();
    }
}
