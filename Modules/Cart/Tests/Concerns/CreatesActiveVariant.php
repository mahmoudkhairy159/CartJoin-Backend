<?php

declare(strict_types=1);

namespace Modules\Cart\Tests\Concerns;

use Modules\Product\App\Enums\ProductStatus;
use Modules\Product\App\Models\Product;
use Modules\Product\App\Models\ProductVariant;

/**
 * Shared helper for creating an active product + variant fixture in Cart tests.
 * Extracted from the duplicated createActiveVariant() across 3 test files.
 */
trait CreatesActiveVariant
{
    protected function createActiveVariant(int $tenantId): ProductVariant
    {
        // `name` and `slug` are **translated** attributes, so they belong in the
        // locale array rather than alongside `sku`. Passing `slug` at the top
        // level made the translatable model write a translation row carrying
        // only a slug, which fails `product_translations.name`'s NOT NULL
        // constraint before the row below could add the name.
        $product = Product::create([
            'tenant_id' => $tenantId,
            'sku' => 'ctest-prod-'.uniqid(),
            'status' => ProductStatus::ACTIVE->value,
            'en' => [
                'name' => 'Cart Test Product '.uniqid(),
                'slug' => 'ctest-prod-'.uniqid(),
            ],
        ]);

        return ProductVariant::create([
            'product_id' => $product->id,
            'tenant_id' => $tenantId,
            'sku' => 'ctest-variant-'.uniqid(),
            'price' => '19.99',
            'is_active' => true,
        ]);
    }
}
