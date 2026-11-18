<?php

declare(strict_types=1);

namespace Modules\Product\App\resources\Vendor\Product;

use Modules\Product\App\resources\Tenant\Product\ProductResource as TenantProductResource;

/**
 * Vendor surface exposes the same shape as the tenant surface; vendor
 * scoping is enforced in the controller (dual vendor_id + tenant_id).
 */
class ProductResource extends TenantProductResource {}
