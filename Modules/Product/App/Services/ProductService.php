<?php

declare(strict_types=1);

namespace Modules\Product\App\Services;

use App\Contracts\Tenancy\TenantContextInterface;
use App\Helpers\MySlugHelper;
use App\Support\ApiPagination;
use Exception;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Maatwebsite\Excel\Facades\Excel;
use Modules\BaseModule\App\Services\BaseService;
use Modules\Currency\App\Support\CatalogCurrency;
use Modules\Product\App\Contracts\ProductImportServiceInterface;
use Modules\Product\App\Contracts\ProductRepositoryInterface;
use Modules\Product\App\Contracts\ProductReviewRepositoryInterface;
use Modules\Product\App\Contracts\ProductReviewServiceInterface;
use Modules\Product\App\Contracts\ProductServiceInterface;
use Modules\Product\App\Enums\ProductStatus;
use Modules\Product\App\Events\ProductSlugsChanged;
use Modules\Product\App\Exports\ProductsExport;
use Modules\Product\App\Models\Product;
use Modules\Product\App\Services\ProductMedia\ProductMediaInputHandler;
use Modules\Product\App\Support\ProductSlug;
use Modules\Product\App\Support\StorefrontProductProjection;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class ProductService extends BaseService implements ProductServiceInterface
{
    public function __construct(
        protected ProductRepositoryInterface $productRepository,
        protected ProductMediaInputHandler $mediaInputHandler,
        protected ProductActivationQuota $activationQuota,
    ) {}

    protected function getRepository(): ProductRepositoryInterface
    {
        return $this->productRepository;
    }

    public function requireTenantProduct(int $tenantId, int $productId): Product
    {
        return $this->productRepository->requireTenantProduct($tenantId, $productId);
    }

    public function requireVendorProduct(int $tenantId, int $vendorId, int $productId, array $with = []): Product
    {
        return $this->productRepository->requireVendorProduct($tenantId, $vendorId, $productId, $with);
    }

    public function publishedPage(int $tenantId, array $filters, CatalogCurrency $currency, int $perPage): LengthAwarePaginator
    {
        return $this->getAll(
            filters: [...$currency->bounds($filters), 'tenantId' => $tenantId, 'published' => true],
            with: StorefrontProductProjection::CARD_RELATIONS,
            selected: StorefrontProductProjection::CARD_COLUMNS,
            perPage: $perPage,
        );
    }

    public function publishedHighlights(int $tenantId, ?int $categoryId, int $limit): Collection
    {
        $selection = $categoryId === null ? ['isFeatured' => 1] : ['categoryId' => $categoryId];

        return $this->productRepository->getAll(
            ['tenantId' => $tenantId, 'published' => true, ...$selection],
            StorefrontProductProjection::CARD_RELATIONS,
            StorefrontProductProjection::CARD_COLUMNS,
        )->limit(ApiPagination::limit($limit))->get();
    }

    public function publishedBySlug(int $tenantId, string $slug): Product
    {
        return $this->productRepository->publishedBySlug($tenantId, $slug);
    }

    /**
     * Create a product. Tenant identity is never trusted from the request
     * body for scoped guards — it is stamped from the authenticated user.
     * Vendor surface also stamps vendor_id from the guard (dual-scoping).
     */
    public function createOne(array $data): Model
    {
        return DB::transaction(function () use ($data) {
            $categories = $data['categories'] ?? null;

            if (! $this->currentGuardIsAdmin()) {
                unset($data['tenant_id']);

                $tenantId = $this->resolvedTenantId();
                if ($tenantId === null) {
                    throw new Exception(__('basemodule::app.unauthenticated'));
                }
                $data['tenant_id'] = $tenantId;

                // Vendor surface: vendor_id stamped from the guard, never the body.
                if (Auth::guard('vendor-api')->check()) {
                    $data['vendor_id'] = Auth::guard('vendor-api')->user()->vendor_id;
                    $data['status'] = ProductStatus::DRAFT;
                    unset($data['published_at'], $data['is_featured']);
                }
            }

            $tenantId = (int) ($data['tenant_id'] ?? 0);
            if ($tenantId > 0) {
                app(ProductReviewRepositoryInterface::class)->lockOwner($tenantId);
            }
            if (in_array(Auth::getDefaultDriver(), ['tenant-api', 'vendor-api'], true)) {
                $data = $this->generateMissingSlugs($data, $tenantId);
            }
            $data = $this->ensureUniqueSkuAndSlug($data, $tenantId);

            // `images[]` must never reach model->create() — it is not a column.
            $galleryFiles = $data['images'] ?? null;
            unset($data['images']);

            $candidate = new Product(Arr::only($data, ['tenant_id', 'vendor_id', 'status', 'published_at']));
            app(ProductReviewServiceInterface::class)->authorizeVisibility($candidate);
            $this->activationQuota->ensureCapacity($candidate);
            $product = parent::createOne($data);

            if ($categories !== null) {
                $this->syncCategories($product, (array) $categories);
            }

            // `images[]` ride on the write as gallery uploads; `image` (the
            // cover) is resolved inside parent::createOne via fileFields().
            $this->mediaInputHandler->handleGalleryUploads($product, array_filter([
                'images' => $galleryFiles,
            ]));

            return $product->fresh(['translations', 'categories', 'brand', 'vendor']);
        });
    }

    public function updateOne(array $data, int $id): bool
    {
        return app(ProductReviewServiceInterface::class)->edit($id, function () use ($data, $id) {
            if (! $this->currentGuardIsAdmin()) {
                // Tenant identity is immutable for scoped guards.
                unset($data['tenant_id']);
            }
            if (Auth::getDefaultDriver() === 'vendor-api') {
                unset($data['status'], $data['published_at'], $data['vendor_id'], $data['is_featured']);
            }

            $product = $this->productRepository->getOneById($id);
            if (! $product) {
                throw new Exception(__('basemodule::app.not-found'));
            }
            if (array_key_exists('tenant_id', $data) && (int) $data['tenant_id'] !== (int) $product->tenant_id) {
                throw ValidationException::withMessages(['tenant_id' => __('product::app.review.errors.immutable_store')]);
            }
            unset($data['tenant_id']);
            if (array_key_exists('vendor_id', $data) && $data['vendor_id'] != $product->vendor_id
                && app(ProductReviewRepositoryInterface::class)->hasHistory($product)) {
                throw ValidationException::withMessages(['vendor_id' => __('product::app.review.errors.immutable_vendor')]);
            }

            $tenantId = (int) $product->tenant_id;
            $data = $this->followMirroredSlug($product, $data);
            $data = $this->ensureUniqueSkuAndSlug($data, $tenantId, $id);
            $slugsBefore = $this->productRepository->storedSlugs($product);
            $wasPublic = $this->productRepository->isPublishedProduct($tenantId, $id);

            // `images[]` must never reach model->update() — it is not a column.
            $galleryFiles = $data['images'] ?? null;
            unset($data['images']);

            $candidate = (clone $product)->fill(Arr::only($data, ['tenant_id', 'vendor_id', 'status', 'published_at', 'sku', 'type']));
            app(ProductReviewServiceInterface::class)->authorizeVisibility($candidate);
            $this->activationQuota->ensureCapacity($candidate, $candidate->status === ProductStatus::ACTIVE && Auth::getDefaultDriver() !== 'vendor-api' && $candidate->isDirty(['sku', 'type']));
            $updated = parent::updateOne($data, $id);

            if (array_key_exists('categories', $data)) {
                $product = $this->productRepository->getOneById($id);
                $this->syncCategories($product, (array) $data['categories']);
            }

            // Gallery uploads ride on the write; `image` (the cover) was
            // replaced inside parent::updateOne via fileFields().
            $product = $this->productRepository->getOneById($id);
            $this->mediaInputHandler->handleGalleryUploads($product, array_filter([
                'images' => $galleryFiles,
            ]));

            if ($updated) {
                $slugsAfter = $this->productRepository->storedSlugs($product);
                if ($wasPublic) {
                    $this->productRepository->recordFormerSlugs($product, array_diff_key($slugsBefore, $slugsAfter));
                }
                if ($slugsBefore !== $slugsAfter) {
                    event(new ProductSlugsChanged($tenantId));
                }
            }

            return $updated;
        }, fn (Product $product): bool => $this->materiallyChanges($product, $data));
    }

    private function materiallyChanges(Product $product, array $data): bool
    {
        foreach ($data as $field => $value) {
            if (in_array($field, ['sort_order', 'is_featured', 'tenant_id'], true)) {
                continue;
            }
            if (Auth::getDefaultDriver() === 'vendor-api' && in_array($field, ['vendor_id', 'status', 'published_at'], true)) {
                continue;
            }
            if ($field === 'images') {
                if (! empty($value)) {
                    return true;
                }
            } elseif ($field === 'categories') {
                $before = $product->categories()->pluck('categories.id')->map(fn ($id) => (int) $id)->sort()->values()->all();
                $after = collect($value)->map(fn ($id) => (int) $id)->sort()->values()->all();
                $primary = $product->categories()->wherePivot('is_primary', 1)->value('categories.id');
                if ($before !== $after || (int) $primary !== (int) (array_values(array_filter((array) $value))[0] ?? 0)) {
                    return true;
                }
            } elseif (is_array($value)) {
                $translation = $product->translate($field);
                foreach ($value as $key => $translated) {
                    if ((string) ($translation?->getAttribute($key)) !== (string) $translated) {
                        return true;
                    }
                }
            } elseif ($value instanceof UploadedFile) {
                return true;
            } else {
                $candidate = clone $product;
                $candidate->fill([$field => $value]);
                if ($candidate->isDirty($field)) {
                    return true;
                }
            }
        }

        return false;
    }

    public function deleteOne(int $id): bool
    {
        return app(ProductReviewServiceInterface::class)->archiveOrDelete($id, fn () => parent::deleteOne($id));
    }

    public function export(array $filters = [], int $chunkSize = 1000): BinaryFileResponse|array
    {
        try {
            $count = $this->productRepository->countForExport($filters);
            if (isset($filters['productIds']) && $count !== count($filters['productIds'])) {
                throw new ModelNotFoundException;
            }

            if ($count === 0) {
                return [
                    'success' => false,
                    'message' => __('product::app.products.export.no_products_found'),
                    'data' => ['estimated_count' => 0],
                ];
            }

            $export = new ProductsExport($filters, $chunkSize);
            $fileName = 'products_export_'.now()->format('Y_m_d_H_i_s').'.xlsx';

            return Excel::download($export, $fileName, \Maatwebsite\Excel\Excel::XLSX, [
                'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            ]);
        } catch (ModelNotFoundException $error) {
            throw $error;
        } catch (Exception $e) {
            return $this->spreadsheetFailure($e, __('product::app.products.export.failed_to_start'));
        }
    }

    /**
     * Dispatch the queued import job. The job handles duplicate-SKU replace
     * semantics (spec edge case) and reports back via notification.
     */
    public function import(UploadedFile $file, int $chunkSize = 500, ?int $tenantId = null, bool $override = true): array
    {
        if ($tenantId !== null && $tenantId !== $this->resolvedTenantId()) {
            throw new AuthorizationException;
        }

        return app(ProductImportServiceInterface::class)->queue($file, $override);
    }

    private function generateMissingSlugs(array $data, int $tenantId): array
    {
        $slugs = [];
        foreach (core()->getSupportedLanguagesKeys() as $locale) {
            $name = $data[$locale]['name'] ?? null;
            if (! is_string($name) || trim($name) === '') {
                continue;
            }

            if (blank($data[$locale]['slug'] ?? null)) {
                $base = rtrim(mb_substr(MySlugHelper::slug($name), 0, 220), '-') ?: 'product';
                $data[$locale]['slug'] = $this->productRepository->uniqueSlugForTenant($base, $tenantId);
            }

            $slugs[$locale] = $data[$locale]['slug'];
        }

        if ($slugs !== [] && blank($data['slug'] ?? null)) {
            $data['slug'] = $slugs[config('app.fallback_locale')] ?? reset($slugs);
        }

        return $data;
    }

    /**
     * Enforce per-tenant SKU uniqueness (descriptive error) and per-tenant
     * slug uniqueness (auto-suffix). Both per Constitution Principle I.
     */
    protected function ensureUniqueSkuAndSlug(array $data, int $tenantId, ?int $ignoreId = null): array
    {
        if ($tenantId === 0) {
            return $data;
        }

        if (filled($data['sku'] ?? null)) {
            if ($this->productRepository->skuExistsInTenant($data['sku'], $tenantId, $ignoreId)) {
                throw ValidationException::withMessages([
                    'sku' => __('product::app.products.sku-already-taken'),
                ]);
            }
        }

        if (filled($data['slug'] ?? null)) {
            $data['slug'] = $this->validUniqueSlug($data['slug'], 'slug', $tenantId, $ignoreId);
        }
        foreach (core()->getSupportedLanguagesKeys() as $locale) {
            if (filled($data[$locale]['slug'] ?? null)) {
                $data[$locale]['slug'] = $this->validUniqueSlug($data[$locale]['slug'], $locale.'.slug', $tenantId, $ignoreId);
            }
        }

        return $data;
    }

    private function followMirroredSlug(Product $product, array $data): array
    {
        $root = $product->getRawOriginal('slug');
        if (! is_string($root) || array_key_exists('slug', $data)) {
            return $data;
        }

        $changes = [];
        foreach ($product->translations as $translation) {
            if ($translation->slug !== $root) {
                continue;
            }
            $new = $data[$translation->locale]['slug'] ?? $root;
            if ($new === $root || ! filled($new)) {
                return $data;
            }
            $changes[$translation->locale] = $new;
        }
        if ($changes !== []) {
            $data['slug'] = $changes[config('app.fallback_locale')] ?? reset($changes);
        }

        return $data;
    }

    private function validUniqueSlug(string $slug, string $field, int $tenantId, ?int $ignoreId): string
    {
        $slug = trim($slug);
        if (! ProductSlug::valid($slug)) {
            throw ValidationException::withMessages([$field => __('product::app.products.invalid-slug')]);
        }

        return $this->productRepository->uniqueSlugForTenant($slug, $tenantId, $ignoreId);
    }

    /**
     * Sync the product ↔ category pivot, marking the first id as primary.
     */
    protected function syncCategories(Product $product, array $categoryIds): void
    {
        $tenantId = (int) $product->tenant_id;

        $sync = [];
        foreach (array_values(array_filter($categoryIds)) as $index => $id) {
            $sync[$id] = ['is_primary' => $index === 0 ? 1 : 0];
        }

        $product->categories()->sync($sync);
    }

    protected function currentGuardIsAdmin(): bool
    {
        return Auth::getDefaultDriver() === 'admin-api' || Auth::guard('admin-api')->check();
    }

    /**
     * Resolve the authenticated tenant id from any scoped guard.
     *
     * For the vendor-api guard, the tenant_id comes from the
     * ResolveVendorTenantMiddleware (which merges it into the request),
     * not from the VendorAdmin model (which has no tenant_id attribute).
     * Tenant-api and user-api continue to read from the authenticated user.
     */
    protected function resolvedTenantId(): ?int
    {
        if (Auth::guard('vendor-api')->check()) {
            return app(TenantContextInterface::class)->id();
        }

        foreach (['tenant-api', 'user-api'] as $guard) {
            if (Auth::guard($guard)->check()) {
                return (int) app(TenantContextInterface::class)->id();
            }
        }

        return null;
    }
}
