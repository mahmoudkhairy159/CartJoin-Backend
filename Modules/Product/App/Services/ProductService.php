<?php

declare(strict_types=1);

namespace Modules\Product\App\Services;

use App\Contracts\Tenancy\TenantContextInterface;
use App\Helpers\MySlugHelper;
use Exception;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Maatwebsite\Excel\Facades\Excel;
use Modules\BaseModule\App\Repositories\CustomBaseRepository;
use Modules\BaseModule\App\Services\BaseService;
use Modules\Product\App\Contracts\ProductServiceInterface;
use Modules\Product\App\Enums\ProductStatus;
use Modules\Product\App\Exports\ProductsExport;
use Modules\Product\App\Jobs\ImportProductsJob;
use Modules\Product\App\Models\Product;
use Modules\Product\App\Repositories\ProductRepository;
use Modules\Product\App\Services\ProductMedia\ProductMediaInputHandler;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class ProductService extends BaseService implements ProductServiceInterface
{
    public function __construct(
        protected ProductRepository $productRepository,
        protected ProductMediaInputHandler $mediaInputHandler,
        protected ProductActivationQuota $activationQuota,
    ) {}

    protected function getRepository(): CustomBaseRepository
    {
        return $this->productRepository;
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
                }
            }

            $tenantId = (int) ($data['tenant_id'] ?? 0);
            if (in_array(Auth::getDefaultDriver(), ['tenant-api', 'vendor-api'], true)) {
                $data = $this->generateMissingSlugs($data, $tenantId);
            }
            $data = $this->ensureUniqueSkuAndSlug($data, $tenantId);

            // `images[]` must never reach model->create() — it is not a column.
            $galleryFiles = $data['images'] ?? null;
            unset($data['images']);

            $this->activationQuota->ensureCapacity(new Product(Arr::only($data, ['tenant_id', 'vendor_id', 'status', 'published_at'])));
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
        return DB::transaction(function () use ($data, $id) {
            if (! $this->currentGuardIsAdmin()) {
                // Tenant identity is immutable for scoped guards.
                unset($data['tenant_id']);
            }

            $product = $this->productRepository->getOneById($id);
            if (! $product) {
                throw new Exception(__('basemodule::app.not-found'));
            }

            $data = $this->ensureUniqueSkuAndSlug($data, (int) $product->tenant_id, $id);

            // `images[]` must never reach model->update() — it is not a column.
            $galleryFiles = $data['images'] ?? null;
            unset($data['images']);

            $candidate = (clone $product)->fill(Arr::only($data, ['tenant_id', 'vendor_id', 'status', 'published_at']));
            $this->activationQuota->ensureCapacity($candidate);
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

            return $updated;
        });
    }

    public function publish(int $id): Model
    {
        return DB::transaction(function () use ($id): Model {
            $product = $this->productRepository->getOneById($id);
            if (! $product) {
                throw new Exception(__('product::app.products.not-found'));
            }

            $product->fill([
                'status' => ProductStatus::ACTIVE,
                'published_at' => $product->published_at ?? now(),
            ]);
            $this->activationQuota->ensureCapacity($product);
            $product->save();

            return $product->fresh();
        });
    }

    public function unpublish(int $id): Model
    {
        $product = $this->productRepository->getOneById($id);
        if (! $product) {
            throw new Exception(__('product::app.products.not-found'));
        }

        $product->update(['status' => ProductStatus::INACTIVE]);

        return $product->fresh();
    }

    public function submitForReview(int $id): Model
    {
        $product = $this->productRepository->getOneById($id);
        if (! $product) {
            throw new Exception(__('product::app.products.not-found'));
        }

        $product->update(['status' => ProductStatus::UNDER_REVIEW]);

        return $product->fresh();
    }

    public function export(array $filters = [], int $chunkSize = 1000): BinaryFileResponse|array
    {
        try {
            $count = $this->productRepository->countForExport($filters);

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
        } catch (Exception $e) {
            return [
                'success' => false,
                'message' => __('product::app.products.export.failed_to_start'),
                'errors' => [$e->getMessage()],
            ];
        }
    }

    /**
     * Dispatch the queued import job. The job handles duplicate-SKU replace
     * semantics (spec edge case) and reports back via notification.
     */
    public function import(UploadedFile $file, int $chunkSize = 500, ?int $tenantId = null, bool $override = true): array
    {
        $tenantId ??= $this->resolvedTenantId();

        if ($tenantId === null) {
            return [
                'success' => false,
                'message' => __('basemodule::app.unauthenticated'),
            ];
        }

        $path = $file->store('product-imports', 's3');

        ImportProductsJob::dispatch($path, $tenantId, $chunkSize, $override);

        return [
            'success' => true,
            'message' => __('product::app.products.import.dispatched'),
            'data' => ['file' => $path],
        ];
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
            $data['slug'] = $this->productRepository->uniqueSlugForTenant($data['slug'], $tenantId, $ignoreId);
        }

        return $data;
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
