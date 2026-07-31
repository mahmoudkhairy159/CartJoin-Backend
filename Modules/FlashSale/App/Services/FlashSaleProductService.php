<?php

declare(strict_types=1);

namespace Modules\FlashSale\App\Services;

use Exception;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Modules\FlashSale\App\Contracts\FlashSaleProductServiceInterface;
use Modules\FlashSale\App\Models\FlashSale;
use Modules\FlashSale\App\Models\FlashSaleProduct;
use Modules\FlashSale\App\Repositories\FlashSaleProductRepository;

class FlashSaleProductService implements FlashSaleProductServiceInterface
{
    public function __construct(
        private readonly FlashSaleProductRepository $flashSaleProductRepository,
    ) {}

    public function getProductsByFlashSale(
        int $flashSaleId,
        array $filters = [],
        array $with = [],
        int $perPage = 15
    ): LengthAwarePaginator {
        return $this->flashSaleProductRepository
            ->getAll(
                array_merge($filters, ['flashSaleId' => $flashSaleId]),
                $with,
            )
            ->paginate($perPage);
    }

    /** @throws Exception */
    public function addProduct(FlashSale $flashSale, array $data): FlashSaleProduct
    {
        $exists = FlashSaleProduct::where('flash_sale_id', $flashSale->id)
            ->where('variant_id', $data['variant_id'])
            ->exists();

        if ($exists) {
            throw new Exception(__('flashsale::app.flash-sale-products.already-exists'));
        }

        // Defensive re-check: the enrolled variant must belong to the same tenant
        // as the flash sale, even though the FormRequest already scopes the
        // validation. The service owns this invariant.
        $variantTenantId = DB::table('product_variants')
            ->where('id', $data['variant_id'])
            ->value('tenant_id');

        if ($variantTenantId !== (int) $flashSale->tenant_id) {
            throw new Exception(__('basemodule::app.not-found'));
        }

        $product = $this->flashSaleProductRepository->createOne(array_merge($data, [
            'flash_sale_id' => $flashSale->id,
            'tenant_id' => $flashSale->tenant_id,
            'sold_count' => 0,
            'is_active' => 1,
        ]));

        if (! $product) {
            throw new Exception(__('basemodule::app.create-failed'));
        }

        return $product;
    }

    /** @throws Exception */
    public function removeProduct(FlashSale $flashSale, int $variantId): bool
    {
        $product = FlashSaleProduct::where('flash_sale_id', $flashSale->id)
            ->where('variant_id', $variantId)
            ->first();

        if (! $product) {
            throw new Exception(__('basemodule::app.not-found'));
        }

        return (bool) $product->delete();
    }

    public function incrementSoldCount(int $flashSaleProductId, int $quantity): bool
    {
        if ($quantity < 1) {
            return false;
        }

        // Single conditional UPDATE: only succeeds when stock_limit is NULL
        // (unlimited) or the increment would not exceed the cap.
        // Returns true when exactly one row was affected.
        $affected = DB::table('flash_sale_products')
            ->where('id', $flashSaleProductId)
            ->where('is_active', 1)
            ->whereRaw('stock_limit IS NULL OR (sold_count + ?) <= stock_limit', [$quantity])
            ->increment('sold_count', $quantity);

        return $affected === 1;
    }
}
