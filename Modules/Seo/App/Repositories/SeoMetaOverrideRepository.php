<?php

declare(strict_types=1);

namespace Modules\Seo\App\Repositories;

use App\Support\ApiPagination;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Modules\BaseModule\App\Repositories\CustomBaseRepository;
use Modules\Brand\App\Models\Brand;
use Modules\Category\App\Models\Category;
use Modules\Cms\App\Models\CmsPage;
use Modules\Product\App\Models\Product;
use Modules\Seo\App\Contracts\SeoMetaOverrideRepositoryInterface;
use Modules\Seo\App\Enums\SeoEntityType;
use Modules\Seo\App\Models\SeoMetaOverride;
use Modules\Tenant\App\Models\Tenant;
use Modules\Tenant\App\Models\TenantSetting;
use Modules\Vendor\App\Enums\TenantVendorStatus;

/**
 * Every tenant scoping rule for meta overrides lives here, so adopting a
 * global tenant scope later is a change to this file rather than a hunt
 * through controllers (per the constitution's tenant-isolation guidance).
 */
class SeoMetaOverrideRepository extends CustomBaseRepository implements SeoMetaOverrideRepositoryInterface
{
    public function model(): string
    {
        return SeoMetaOverride::class;
    }

    public function fileFields(): array
    {
        return [];
    }

    public function create(array $data): SeoMetaOverride
    {
        return parent::createOne($data);
    }

    /**
     * `$id` is intentionally untyped — BaseRepository::update(array, $id)
     * declares it untyped and PHP forbids a child adding a type a concrete
     * parent left off.
     */
    public function update(array $data, $id): SeoMetaOverride
    {
        return parent::updateOne($data, (int) $id);
    }

    public function findOverride(int $tenantId, SeoEntityType $entityType, int $entityId, string $locale = SeoMetaOverride::SHARED_LOCALE): ?SeoMetaOverride
    {
        return SeoMetaOverride::where('tenant_id', $tenantId)
            ->where('entity_type', $entityType->value)
            ->where('entity_id', $entityId)
            ->where('locale', $locale)
            ->first();
    }

    public function forEntity(int $tenantId, SeoEntityType $entityType, int $entityId): Collection
    {
        return SeoMetaOverride::where('tenant_id', $tenantId)
            ->where('entity_type', $entityType->value)
            ->where('entity_id', $entityId)
            ->get()
            ->keyBy('locale');
    }

    public function overridesForType(int $tenantId, SeoEntityType $entityType): Collection
    {
        return SeoMetaOverride::where('tenant_id', $tenantId)
            ->where('entity_type', $entityType->value)
            ->get()
            ->groupBy('entity_id')
            ->map(fn ($overrides) => $overrides->keyBy('locale'));
    }

    public function listEntities(SeoEntityType $type, int $tenantId, string $search, int $perPage): LengthAwarePaginator
    {
        $label = $type === SeoEntityType::PAGE ? 'title' : 'name';

        return $this->entityQuery($type, $tenantId)
            ->select('id')
            ->with('translations')
            ->when($search !== '', fn (Builder $query) => $query->whereTranslationLike($label, '%'.$search.'%'))
            ->orderBy('id')
            ->paginate(ApiPagination::limit($perPage))
            ->through(fn (Model $record): array => [
                'id' => (int) $record->getKey(),
                'name' => $record->getAttribute($label) ?: '#'.$record->getKey(),
            ]);
    }

    public function entityExists(SeoEntityType $type, int $tenantId, int $entityId): bool
    {
        return $this->entityQuery($type, $tenantId)->whereKey($entityId)->exists();
    }

    public function findProductForMeta(int $tenantId, int $productId, bool $withVariants = false): ?Product
    {
        return $this->entityQuery(SeoEntityType::PRODUCT, $tenantId)
            ->with('translations')
            ->when($withVariants, fn (Builder $query) => $query->with(['variants' => fn ($variants) => $variants->where('tenant_id', $tenantId)]))
            ->find($productId);
    }

    public function publicEntityExists(SeoEntityType $type, int $tenantId, int $entityId): bool
    {
        $query = $this->entityQuery($type, $tenantId)->whereKey($entityId);

        return match ($type) {
            SeoEntityType::PRODUCT, SeoEntityType::PAGE => $query->published()->exists(),
            SeoEntityType::CATEGORY, SeoEntityType::BRAND => $query->active()->exists(),
        };
    }

    private function entityQuery(SeoEntityType $type, int $tenantId): Builder
    {
        $model = match ($type) {
            SeoEntityType::PRODUCT => Product::class,
            SeoEntityType::CATEGORY => Category::class,
            SeoEntityType::PAGE => CmsPage::class,
            SeoEntityType::BRAND => Brand::class,
        };

        return $model::query()->where('tenant_id', $tenantId);
    }

    /**
     * Legacy shared metadata and locale-specific overrides have separate rows.
     */
    public function upsert(int $tenantId, SeoEntityType $entityType, int $entityId, array $data, string $locale = SeoMetaOverride::SHARED_LOCALE): SeoMetaOverride
    {
        return SeoMetaOverride::updateOrCreate(
            [
                'tenant_id' => $tenantId,
                'entity_type' => $entityType->value,
                'entity_id' => $entityId,
                'locale' => $locale,
            ],
            $data,
        );
    }

    public function listForTenant(int $tenantId, array $filters = [], int $perPage = 15): LengthAwarePaginator
    {
        return SeoMetaOverride::where('tenant_id', $tenantId)
            ->filter($filters)
            ->latest()
            ->paginate(ApiPagination::limit($perPage));
    }

    /**
     * Platform-admin surface only — deliberately unscoped by tenant.
     */
    public function listGlobal(array $filters = [], int $perPage = 15): LengthAwarePaginator
    {
        return SeoMetaOverride::filter($filters)
            ->latest()
            ->paginate(ApiPagination::limit($perPage));
    }

    public function findCategoryForMeta(int $tenantId, int $entityId): ?Category
    {
        return $this->entityQuery(SeoEntityType::CATEGORY, $tenantId)->with('translations')->find($entityId);
    }

    public function findCmsPageForMeta(int $tenantId, int $entityId): ?CmsPage
    {
        return $this->entityQuery(SeoEntityType::PAGE, $tenantId)->with('translations')->find($entityId);
    }

    public function findBrandForMeta(int $tenantId, int $entityId): ?Brand
    {
        return $this->entityQuery(SeoEntityType::BRAND, $tenantId)->with('translations')->find($entityId);
    }

    public function tenantCode(int $tenantId): ?string
    {
        return Tenant::withoutActiveScope()->whereKey($tenantId)->value('code');
    }

    public function customRobots(int $tenantId): ?string
    {
        return TenantSetting::where('tenant_id', $tenantId)->value('seo_robots_custom');
    }

    public function sitemapSource(int $tenantId, SeoEntityType $type, array $outOfStock = []): Builder
    {
        $query = $this->entityQuery($type, $tenantId);

        return match ($type) {
            SeoEntityType::PRODUCT => $query->published()
                ->whereDoesntHave('vendor', fn (Builder $vendor) => $vendor->whereHas('tenantVendors', fn (Builder $link) => $link->where('tenant_id', $tenantId)->where('status', TenantVendorStatus::SUSPENDED->value)))
                ->when($outOfStock !== [], fn (Builder $products) => $products->whereIntegerNotInRaw('products.id', $outOfStock))
                ->select(['products.id', 'products.slug', 'products.updated_at'])->with('translations'),
            SeoEntityType::PAGE => $query->published()->with('translations'),
            SeoEntityType::CATEGORY, SeoEntityType::BRAND => $query->active(),
        };
    }
}
