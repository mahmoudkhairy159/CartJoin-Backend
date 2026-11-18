<?php

declare(strict_types=1);

namespace Modules\Product\App\Services;

use Exception;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Modules\BaseModule\App\Repositories\CustomBaseRepository;
use Modules\BaseModule\App\Services\BaseService;
use Modules\Product\App\Contracts\ProductReviewServiceInterface;
use Modules\Product\App\Contracts\ProductVariantServiceInterface;
use Modules\Product\App\Enums\ProductStatus;
use Modules\Product\App\Models\Product;
use Modules\Product\App\Repositories\ProductVariantRepository;

class ProductVariantService extends BaseService implements ProductVariantServiceInterface
{
    public function __construct(
        protected ProductVariantRepository $variantRepository
    ) {}

    protected function getRepository(): CustomBaseRepository
    {
        return $this->variantRepository;
    }

    /**
     * Generate one ProductVariant per row of the cartesian product of the
     * supplied attribute-value matrix. Each variant is linked to its
     * defining AttributeValue set via the product_variant_attributes pivot.
     *
     * @param  array<string, int[]>  $matrix
     * @return Collection<int, Model>
     */
    public function generate(Product $product, array $matrix): Collection
    {
        $tenantId = (int) $product->tenant_id;
        $combinations = $this->variantRepository->cartesianProduct($matrix);

        if (empty($combinations)) {
            return collect();
        }

        return app(ProductReviewServiceInterface::class)->edit($product->id, function (Product $product) use ($combinations) {
            $tenantId = (int) $product->tenant_id;
            $product->loadMissing('tenant');
            if ($product->status === ProductStatus::ACTIVE && Auth::getDefaultDriver() !== 'vendor-api') {
                app(ProductActivationQuota::class)->ensureCapacity($product, true);
            }
            $created = [];
            $suffix = 1;

            foreach ($combinations as $combination) {
                $sku = $this->buildVariantSku($product, $tenantId, $suffix);

                /** @var Model $variant */
                $variant = $this->variantRepository->createOne([
                    'product_id' => $product->id,
                    'tenant_id' => $tenantId,
                    'sku' => $sku,
                    'name' => null,
                    'price' => 0,
                    'is_active' => 1,
                    'sort_order' => $suffix - 1,
                ]);

                $variant->attributeValues()->sync($combination);

                $created[] = $variant->fresh(['attributeValues.attribute']);
                $suffix++;
            }

            return collect($created);
        });
    }

    public function updateVariant(int $productId, int $variantId, array $data): Model
    {
        unset($data['product_id'], $data['tenant_id']);
        if (array_key_exists('is_active', $data)) {
            if ($data['is_active'] === null) {
                unset($data['is_active']);
            } else {
                $data['is_active'] = (int) filter_var($data['is_active'], FILTER_VALIDATE_BOOLEAN);
            }
        }
        $material = function (Product $product) use ($productId, $variantId, $data): bool {
            $variant = $this->variantRepository->getOneById($variantId);
            if (! $variant || (int) $variant->product_id !== $productId) {
                throw new Exception(__('product::app.products.not-found'));
            }

            return $this->materiallyChanges($variant, $data);
        };

        return app(ProductReviewServiceInterface::class)->edit($productId, function (Product $product) use ($productId, $variantId, $data) {
            $variant = $this->variantRepository->getOneById($variantId);
            if (! $variant || (int) $variant->product_id !== $productId) {
                throw new Exception(__('product::app.products.not-found'));
            }

            // SKU (if provided) must remain per-tenant unique.
            if (! empty($data['sku']) && $data['sku'] !== $variant->sku) {
                if ($this->variantRepository->skuExistsInTenant($data['sku'], (int) $variant->tenant_id, $variantId)) {
                    throw ValidationException::withMessages(['sku' => __('product::app.products.sku-already-taken')]);
                }
            }

            if (array_key_exists('is_active', $data)) {
                if ($data['is_active'] === null) {
                    unset($data['is_active']);
                } else {
                    $data['is_active'] = (int) filter_var($data['is_active'], FILTER_VALIDATE_BOOLEAN);
                }
            }
            $newIdentity = (isset($data['sku']) && $data['sku'] !== $variant->sku)
                || (isset($data['is_active']) && $data['is_active'] === 1 && ! $variant->is_active);
            if (array_key_exists('attributeValues', $data)) {
                $before = $variant->attributeValues()->pluck('attribute_values.id')->map(fn ($id) => (int) $id)->sort()->values()->all();
                $after = collect($data['attributeValues'])->map(fn ($id) => (int) $id)->sort()->values()->all();
                $newIdentity = $newIdentity || $before !== $after;
            }
            if ($newIdentity && $product->status === ProductStatus::ACTIVE && Auth::getDefaultDriver() !== 'vendor-api') {
                app(ProductActivationQuota::class)->ensureCapacity($product, true);
            }
            $variant->update($data);

            if (array_key_exists('attributeValues', $data)) {
                $variant->attributeValues()->sync((array) $data['attributeValues']);
            }

            return $variant->fresh(['attributeValues.attribute', 'image']);
        }, $material);
    }

    public function deleteVariant(int $productId, int $variantId): bool
    {
        return app(ProductReviewServiceInterface::class)->edit($productId, function () use ($productId, $variantId) {
            $variant = $this->variantRepository->getOneById($variantId);
            if (! $variant || (int) $variant->product_id !== $productId) {
                throw new Exception(__('product::app.products.not-found'));
            }

            return (bool) $this->variantRepository->deleteOne($variantId);
        });
    }

    /**
     * Delegate to the repository so controllers never touch the repo directly.
     *
     * @return Collection<int, Model>
     */
    public function getForProduct(int $productId): Collection
    {
        return $this->variantRepository->getForProduct($productId);
    }

    /**
     * Build a per-tenant unique SKU: {TENANT_CODE}-{PRODUCT_SKU}-{N}
     * (spec assumption). Falls back to a numeric suffix if tenant code
     * or product SKU is unavailable.
     */
    protected function buildVariantSku(Product $product, int $tenantId, int $suffix): string
    {
        $tenantCode = optional($product->tenant)->code ?? 'T'.$tenantId;
        $productSku = $product->sku ?: 'P'.$product->id;

        $sku = strtoupper("{$tenantCode}-{$productSku}-{$suffix}");

        // De-duplicate against existing tenant variant SKUs.
        $final = $sku;
        $n = $suffix;
        while ($this->variantRepository->skuExistsInTenant($final, $tenantId)) {
            $n++;
            $final = strtoupper("{$tenantCode}-{$productSku}-{$n}");
        }

        return $final;
    }

    private function materiallyChanges(Model $variant, array $data): bool
    {
        foreach ($data as $field => $value) {
            if (in_array($field, ['price', 'compare_at_price', 'cost_price', 'sort_order'], true)) {
                continue;
            }
            if ($field === 'attributeValues') {
                $before = $variant->attributeValues()->pluck('attribute_values.id')->map(fn ($id) => (int) $id)->sort()->values()->all();
                $after = collect($value)->map(fn ($id) => (int) $id)->sort()->values()->all();
                if ($before !== $after) {
                    return true;
                }
            } elseif (is_array($value)) {
                $translation = $variant->translate($field);
                foreach ($value as $key => $translated) {
                    if ((string) ($translation?->getAttribute($key)) !== (string) $translated) {
                        return true;
                    }
                }
            } elseif ($field === 'is_active') {
                if ((bool) $variant->is_active !== (bool) $value) {
                    return true;
                }
            } elseif ($field === 'weight' && $variant->weight !== null && $value !== null && is_numeric($value)) {
                if (bccomp((string) $variant->weight, (string) $value, 3) !== 0) {
                    return true;
                }
            } elseif ((string) $variant->getAttribute($field) !== (string) $value) {
                return true;
            }
        }

        return false;
    }
}
