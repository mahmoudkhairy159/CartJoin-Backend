<?php

declare(strict_types=1);

namespace Modules\Pricing\App\Contracts;

use DateTimeInterface;
use Modules\BaseModule\App\Contracts\CrudRepositoryInterface;
use Modules\Pricing\App\DTOs\PriceContext;

interface ProductPriceRepositoryInterface extends CrudRepositoryInterface
{
    public function tenantExists(int $tenantId): bool;

    public function quoteProductId(PriceContext $ctx, int $variantId, bool $allowUndatedStoreProduct = false): ?int;

    public function regularTier(PriceContext $ctx, int $variantId, DateTimeInterface $evaluatedAt, bool $allowVendor): ?string;

    public function variantPrice(int $tenantId, int $variantId): ?string;
}
