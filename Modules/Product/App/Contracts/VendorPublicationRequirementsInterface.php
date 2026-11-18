<?php

declare(strict_types=1);

namespace Modules\Product\App\Contracts;

use Modules\Product\App\Models\Product;

/** Optional operational requirements; Product retains mode, quota and publication ownership. */
interface VendorPublicationRequirementsInterface
{
    public function assertEligible(Product $product): void;
}
