<?php

declare(strict_types=1);

namespace Modules\Promotion\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Modules\Promotion\App\Models\PromotionRedemption;

/**
 * @extends Factory<PromotionRedemption>
 */
class PromotionRedemptionFactory extends Factory
{
    protected $model = PromotionRedemption::class;

    public function definition(): array
    {
        return [
            'tenant_id' => 1,
            'promotion_id' => 1,
            'user_id' => null,
            'order_id' => null,
            'discount_amount' => $this->faker->randomFloat(2, 1, 100),
        ];
    }
}
