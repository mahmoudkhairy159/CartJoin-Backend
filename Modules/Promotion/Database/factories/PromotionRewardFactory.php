<?php

declare(strict_types=1);

namespace Modules\Promotion\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Modules\Promotion\App\Models\PromotionReward;

/**
 * @extends Factory<PromotionReward>
 */
class PromotionRewardFactory extends Factory
{
    protected $model = PromotionReward::class;

    public function definition(): array
    {
        return [
            'tenant_id' => 1,
            'promotion_id' => 1,
            'reward_type' => $this->faker->randomElement(['percentage_off', 'fixed_amount_off', 'free_shipping']),
            'payload_json' => [],
        ];
    }
}
