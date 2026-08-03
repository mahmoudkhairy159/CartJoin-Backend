<?php

declare(strict_types=1);

namespace Modules\Promotion\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Modules\Promotion\App\Models\PromotionRule;

/**
 * @extends Factory<PromotionRule>
 */
class PromotionRuleFactory extends Factory
{
    protected $model = PromotionRule::class;

    public function definition(): array
    {
        return [
            'tenant_id' => 1,
            'promotion_id' => 1,
            'condition_type' => $this->faker->randomElement(['cart_total_above', 'category_in', 'product']),
            'payload_json' => [],
        ];
    }
}
