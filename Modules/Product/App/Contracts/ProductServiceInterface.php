<?php

declare(strict_types=1);

namespace Modules\Product\App\Contracts;

use Modules\BaseModule\App\Contracts\BaseServiceInterface;
use Modules\Product\App\Models\Product;

interface ProductServiceInterface extends BaseServiceInterface
{
    public function requireTenantProduct(int $tenantId, int $productId): Product;

    /** @param list<string> $with */
    public function requireVendorProduct(int $tenantId, int $vendorId, int $productId, array $with = []): Product;

    public function publishedBySlug(int $tenantId, string $slug): Product;
}
