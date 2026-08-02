<?php

declare(strict_types=1);

namespace Modules\Cart\Tests\Concerns;

use Illuminate\Support\Facades\DB;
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
        $product = Product::create([
            'tenant_id' => $tenantId,
            'sku' => 'ctest-prod-' . uniqid(),
            'slug' => 'ctest-prod-' . uniqid(),
            'status' => ProductStatus::ACTIVE->value,
        ]);

        DB::table('product_translations')->insert([
            'product_id' => $product->id,
            'locale' => 'en',
            'name' => 'Cart Test Product ' . uniqid(),
            'slug' => 'cart-test-product-' . uniqid(),
        ]);

        return ProductVariant::create([
            'product_id' => $product->id,
            'tenant_id' => $tenantId,
            'sku' => 'ctest-variant-' . uniqid(),
            'price' => '19.99',
            'is_active' => true,
        ]);
    }
}
