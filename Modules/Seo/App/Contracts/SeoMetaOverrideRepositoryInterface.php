<?php

declare(strict_types=1);

namespace Modules\Seo\App\Contracts;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Modules\Brand\App\Models\Brand;
use Modules\Category\App\Models\Category;
use Modules\Cms\App\Models\CmsPage;
use Modules\Product\App\Models\Product;
use Modules\Seo\App\Enums\SeoEntityType;
use Modules\Seo\App\Models\SeoMetaOverride;

interface SeoMetaOverrideRepositoryInterface
{
    public function findOverride(int $tenantId, SeoEntityType $entityType, int $entityId, string $locale = SeoMetaOverride::SHARED_LOCALE): ?SeoMetaOverride;

    public function forEntity(int $tenantId, SeoEntityType $entityType, int $entityId): Collection;

    public function overridesForType(int $tenantId, SeoEntityType $entityType): Collection;

    public function listEntities(SeoEntityType $type, int $tenantId, string $search, int $perPage): LengthAwarePaginator;

    public function entityExists(SeoEntityType $type, int $tenantId, int $entityId): bool;

    public function findProductForMeta(int $tenantId, int $productId, bool $withVariants = false): ?Product;

    public function publicEntityExists(SeoEntityType $type, int $tenantId, int $entityId): bool;

    public function upsert(int $tenantId, SeoEntityType $entityType, int $entityId, array $data, string $locale = SeoMetaOverride::SHARED_LOCALE): SeoMetaOverride;

    public function listGlobal(array $filters = [], int $perPage = 15): LengthAwarePaginator;

    public function findCategoryForMeta(int $tenantId, int $entityId): ?Category;

    public function findCmsPageForMeta(int $tenantId, int $entityId): ?CmsPage;

    public function findBrandForMeta(int $tenantId, int $entityId): ?Brand;

    public function tenantCode(int $tenantId): ?string;

    public function customRobots(int $tenantId): ?string;

    public function sitemapSource(int $tenantId, SeoEntityType $type, array $outOfStock = []): Builder;
}
