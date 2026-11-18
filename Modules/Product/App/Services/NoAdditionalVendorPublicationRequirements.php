<?php

declare(strict_types=1);

namespace Modules\Product\App\Services;

use Modules\Product\App\Contracts\VendorPublicationRequirementsInterface;
use Modules\Product\App\Models\Product;

/** Default when MarketplaceOps is not installed. Canonical producer gates still apply. */
final class NoAdditionalVendorPublicationRequirements implements VendorPublicationRequirementsInterface
{
    public function assertEligible(Product $product): void {}
}
