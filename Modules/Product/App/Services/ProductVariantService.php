<?php

declare(strict_types=1);

namespace Modules\Product\App\Services;

use Exception;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Modules\BaseModule\App\Repositories\CustomBaseRepository;
use Modules\BaseModule\App\Services\BaseService;
use Modules\Product\App\Contracts\ProductVariantServiceInterface;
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

        // Load the tenant relation once before the loop to prevent N+1 queries
        // inside buildVariantSku(), which accesses $product->tenant->code.
        $product->loadMissing('tenant');

        return DB::transaction(function () use ($product, $tenantId, $combinations) {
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

    public function updateVariant(int $variantId, array $data): Model
    {
        $variant = $this->variantRepository->getOneById($variantId);
        if (! $variant) {
            throw new Exception(__('product::app.products.not-found'));
        }

        // SKU (if provided) must remain per-tenant unique.
        if (! empty($data['sku']) && $data['sku'] !== $variant->sku) {
            if ($this->variantRepository->skuExistsInTenant($data['sku'], (int) $variant->tenant_id, $variantId)) {
                throw new Exception(__('product::app.products.sku-already-taken'));
            }
        }

        $variant->update($data);

        if (array_key_exists('attributeValues', $data)) {
            $variant->attributeValues()->sync((array) $data['attributeValues']);
        }

        return $variant->fresh(['attributeValues.attribute', 'image']);
    }

    public function deleteVariant(int $variantId): bool
    {
        return (bool) $this->variantRepository->deleteOne($variantId);
    }

    /**
     * Delegate to the repository so controllers never touch the repo directly.
     *
     * @return \Illuminate\Support\Collection<int, \Illuminate\Database\Eloquent\Model>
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

    /**
     * Resolve the authenticated tenant id from any scoped guard.
     * Kept for symmetry even though variants inherit tenant from the product.
     */
    protected function resolvedTenantId(): ?int
    {
        foreach (['tenant-api', 'user-api', 'vendor-api'] as $guard) {
            if (Auth::guard($guard)->check()) {
                return (int) Auth::guard($guard)->user()->tenant_id;
            }
        }

        return null;
    }
}
