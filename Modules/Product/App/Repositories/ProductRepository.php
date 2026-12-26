<?php

declare(strict_types=1);

namespace Modules\Product\App\Repositories;

use App\Support\AdminDropdown;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Modules\BaseModule\App\Repositories\CustomBaseRepository;
use Modules\Product\App\Contracts\ProductRepositoryInterface;
use Modules\Product\App\Enums\ProductStatus;
use Modules\Product\App\Models\Product;
use Modules\Product\App\Support\ProductSlug;
use Modules\Product\App\Support\StorefrontProductProjection;

class ProductRepository extends CustomBaseRepository implements ProductRepositoryInterface
{
    public function reviewQuery(): Builder
    {
        return $this->applyTenantPredicate($this->model->newQuery());
    }

    public function model(): string
    {
        return Product::class;
    }

    public function requireTenantProduct(int $tenantId, int $productId): Product
    {
        return $this->model->newQuery()->where('tenant_id', $tenantId)->findOrFail($productId);
    }

    /** @param list<string> $with */
    public function requireVendorProduct(int $tenantId, int $vendorId, int $productId, array $with = []): Product
    {
        return $this->model->newQuery()
            ->where('tenant_id', $tenantId)
            ->where('vendor_id', $vendorId)
            ->with($with)
            ->findOrFail($productId);
    }

    public function publishedBySlug(int $tenantId, string $slug): Product
    {
        return $this->model->newQuery()
            ->where('tenant_id', $tenantId)
            ->where('slug', $slug)
            ->published()
            ->with(StorefrontProductProjection::DETAIL_RELATIONS)
            ->firstOrFail();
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
            $suffix = '-'.$counter;
            $slug = mb_substr($base, 0, 255 - strlen($suffix)).$suffix;
        }

        return $slug;
    }

    public function hasPublishedSlug(int $tenantId, string $slug): bool
    {
        return $this->model->newQuery()
            ->where('tenant_id', $tenantId)->published()
            ->where(fn ($query) => $query->where('slug', $slug)
                ->orWhereHas('translations', fn ($translation) => $translation->where('slug', $slug)))
            ->exists();
    }

    public function existsForRedirectTarget(int $tenantId, int $productId): bool
    {
        return $this->existsForTenant($tenantId, $productId);
    }

    public function existsForTenant(int $tenantId, int $productId): bool
    {
        return $this->model->newQuery()->where('tenant_id', $tenantId)->whereKey($productId)->exists();
    }

    public function findRedirectTarget(int $tenantId, int $productId, bool $published): ?Product
    {
        return $this->model->newQuery()->where('tenant_id', $tenantId)->with('translations')
            ->when($published, fn (Builder $query) => $query->published())->find($productId);
    }

    public function isPublishedProduct(int $tenantId, int $productId): bool
    {
        return $this->model->newQuery()->where('tenant_id', $tenantId)->whereKey($productId)->published()->exists();
    }

    /** @return array<string, array{slug: string, locale: ?string}> */
    public function storedSlugs(Product $product): array
    {
        $slugs = [];
        $root = $product->getRawOriginal('slug');
        if (is_string($root) && ProductSlug::valid($root)) {
            $slugs[ProductSlug::key($root)] = ['slug' => $root, 'locale' => null];
        }
        foreach ($product->load('translations')->translations as $translation) {
            if (is_string($translation->slug) && ProductSlug::valid($translation->slug)) {
                $slugs[ProductSlug::key($translation->slug)] ??= ['slug' => $translation->slug, 'locale' => $translation->locale];
            }
        }

        return $slugs;
    }

    public function recordFormerSlugs(Product $product, array $slugs): void
    {
        foreach ($slugs as $key => $path) {
            DB::table('product_slug_history')->insertOrIgnore([
                'tenant_id' => (int) $product->tenant_id,
                'product_id' => (int) $product->id,
                'path_key' => $key,
            ] + $path);
        }
    }

    /** @return array{product: Product, locale: ?string}|null */
    public function findPublishedSlugHistory(int $tenantId, string $slug): ?array
    {
        if (! ProductSlug::valid($slug)) {
            return null;
        }
        $alias = DB::table('product_slug_history')->where('tenant_id', $tenantId)
            ->where('path_key', ProductSlug::key($slug))->first(['product_id', 'locale']);
        if ($alias === null) {
            return null;
        }
        $product = $this->model->newQuery()->where('tenant_id', $tenantId)
            ->with('translations')->published()->find($alias->product_id);

        return $product === null ? null : ['product' => $product, 'locale' => $alias->locale];
    }

    protected function slugExistsInTenant(string $slug, int $tenantId, ?int $ignoreId): bool
    {
        return DB::table('product_slug_history')->where('tenant_id', $tenantId)
            ->where('path_key', ProductSlug::key($slug))
            ->when($ignoreId, fn ($query) => $query->where('product_id', '!=', $ignoreId))
            ->exists() || $this->model
            ->where('tenant_id', $tenantId)
            ->where(function ($q) use ($slug) {
                $q->where('slug', $slug)
                    ->orWhereHas('translations', fn ($t) => $t->where('slug', $slug));
            })
            ->when($ignoreId, fn ($q) => $q->where('id', '!=', $ignoreId))
            ->exists();
    }

    public function lockActiveVendorProducts(Product $product, int $limit): int
    {
        // Create, update, publish and import hold this lock through the write.
        DB::table('tenants')->where('id', $product->tenant_id)->lockForUpdate()->firstOrFail(['id']);

        return DB::table('products')
            ->where('tenant_id', $product->tenant_id)
            ->where('vendor_id', $product->vendor_id)
            ->where('status', ProductStatus::ACTIVE->value)
            ->when($product->exists, fn ($query) => $query->where('id', '!=', $product->id))
            ->limit($limit)
            ->lockForUpdate()
            ->pluck('id')
            ->count();

    }
}
