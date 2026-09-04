<?php

declare(strict_types=1);

namespace Modules\Product\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;
use Modules\Product\App\Models\Product;

/**
 * @extends Factory<Product>
 */
class ProductFactory extends Factory
{
    protected $model = Product::class;

    public function definition(): array
    {
        $unique = Str::random(12);

        return [
            'tenant_id' => 1,
            'vendor_id' => null,
            'type' => 1, // SIMPLE
            'status' => 1,
            'sku' => 'SKU-'.$unique,
            // `name` and `slug` are translated attributes (astrotomic) that
            // land on `product_translations`, where `name` is NOT NULL —
            // omitting it made every Product::factory() call fail on insert.
            'name' => 'Test Product '.$unique,
            'slug' => 'product-'.$unique,
            'is_featured' => 0,
            'sort_order' => 0,
        ];
    }
}
