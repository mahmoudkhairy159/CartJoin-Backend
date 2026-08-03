<?php

declare(strict_types=1);

namespace Modules\Order\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Modules\Order\App\Models\OrderItem;

/**
 * @extends Factory<OrderItem>
 */
class OrderItemFactory extends Factory
{
    protected $model = OrderItem::class;

    public function definition(): array
    {
        return [
            'order_id' => 1,
            'tenant_id' => 1,
            'variant_id' => 1,
            'product_id' => 1,
            'product_name' => $this->faker->words(3, true),
            'variant_name' => $this->faker->words(2, true),
            'sku' => 'SKU-'.$this->faker->unique()->numerify('######'),
            'unit_price' => $this->faker->randomFloat(2, 10, 500),
            'unit_discount' => '0.00',
            'tax_amount' => $this->faker->randomFloat(2, 0, 30),
            'quantity' => $this->faker->numberBetween(1, 5),
            'line_total' => '0.00',
            'image_url' => null,
        ];
    }

    public function withDiscount(): static
    {
        return $this->state(fn (array $attributes) => [
            'unit_discount' => $this->faker->randomFloat(2, 1, 50),
        ]);
    }

    public function withImage(): static
    {
        return $this->state(fn (array $attributes) => [
            'image_url' => $this->faker->imageUrl(400, 400, 'product'),
        ]);
    }
}
