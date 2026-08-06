<?php

declare(strict_types=1);

namespace Modules\Refund\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Modules\Refund\App\Models\RefundItem;

/**
 * @extends Factory<RefundItem>
 */
class RefundItemFactory extends Factory
{
    protected $model = RefundItem::class;

    public function definition(): array
    {
        return [
            'refund_id' => 1,
            'order_item_id' => 1,
            'quantity' => 1,
            'amount' => $this->faker->randomFloat(2, 1, 100),
            'tax_amount' => '0.00',
        ];
    }
}
