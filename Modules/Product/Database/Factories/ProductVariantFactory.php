<?php

declare(strict_types=1);

namespace Modules\Product\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;
use Modules\Product\App\Models\ProductVariant;

/**
 * @extends Factory<ProductVariant>
 *
 * `sku` is unique per tenant, so it is randomised rather than sequenced —
 * two variants built for the same tenant in one test must not collide.
 */
class ProductVariantFactory extends Factory
{
    protected $model = ProductVariant::class;

    public function definition(): array
    {
        $unique = Str::random(12);

        return [
            'product_id' => 1,
            'tenant_id' => 1,
            'sku' => 'VAR-'.$unique,
            'price' => '10.00',
            'is_active' => 1,
            'sort_order' => 1,
        ];
    }

    public function inactive(): static
    {
        return $this->state(fn (array $attributes): array => [
            'is_active' => 0,
        ]);
    }
}
