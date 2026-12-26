<?php

declare(strict_types=1);

namespace Modules\Product\App\Contracts;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Modules\BaseModule\App\Contracts\BaseServiceInterface;
use Modules\Product\App\Models\Product;

interface ProductVariantServiceInterface extends BaseServiceInterface
{
    /**
     * Auto-generate all variant combinations from the supplied attribute-value
     * matrix (e.g. ['size' => [1,2], 'color' => [10,11]] → 4 variants).
     *
     * @param  array<string, int[]>  $matrix
     * @return Collection<int, Model>
     */
    public function generate(Product $product, array $matrix): Collection;

    public function updateVariant(int $productId, int $variantId, array $data): Model;

    public function deleteVariant(int $productId, int $variantId): bool;

    /**
     * Page through variants belonging to a product, ordered by sort_order.
     * Tenant ownership must be verified by the caller before invoking this.
     */
    public function getForProduct(int $productId, int $perPage, int $page = 1): LengthAwarePaginator;
}
