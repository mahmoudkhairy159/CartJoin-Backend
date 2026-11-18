<?php

declare(strict_types=1);

namespace Modules\Inventory\App\Services;

use App\Contracts\Tenancy\TenantContextInterface;
use Modules\Inventory\App\Contracts\CheckoutStockReadInterface;
use Modules\Inventory\App\Contracts\CheckoutStockReadRepositoryInterface;

final readonly class CheckoutStockReadService implements CheckoutStockReadInterface
{
    public function __construct(private CheckoutStockReadRepositoryInterface $repository, private TenantContextInterface $context) {}

    public function available(int $tenantId, int $variantId, int $quantity): bool
    {
        if ($tenantId < 1 || $variantId < 1 || $quantity < 1 || $this->context->id() !== $tenantId) {
            return false;
        }

        return $this->repository->available($tenantId, $variantId, $quantity);
    }
}
