<?php

declare(strict_types=1);

namespace Modules\FlashSale\App\Contracts;

use DateTimeInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Collection;
use Modules\BaseModule\App\Contracts\CrudRepositoryInterface;
use Modules\FlashSale\App\Models\FlashSale;
use Modules\FlashSale\App\Models\FlashSaleProduct;
use Modules\Product\App\Models\Product;
use Modules\Product\App\Models\ProductVariant;

interface FlashSaleProductRepositoryInterface extends CrudRepositoryInterface
{
    public function winningOffer(int $tenantId, int $variantId, DateTimeInterface $evaluatedAt): ?FlashSaleProduct;

    public function visibleEnrollments(Builder|HasMany $query, int $tenantId): Builder|HasMany;

    public function checkoutBalances(int $tenantId, array $variantIds): Collection;

    public function inTenant(int $tenantId): Builder;

    public function variant(int $tenantId, int $variantId): ProductVariant;

    public function product(int $tenantId, int $id, bool $published): Product;

    public function storeEnrollment(FlashSaleProduct $row): void;

    public function proposal(FlashSale $sale, int $variantId, int $vendorId): Builder;

    public function enrollment(FlashSale $sale, int $variantId): FlashSaleProduct;

    public function incrementWithinLimit(int $tenantId, int $flashSaleProductId, int $quantity): bool;

    public function deleteEnrollment(FlashSaleProduct $row): void;
}
