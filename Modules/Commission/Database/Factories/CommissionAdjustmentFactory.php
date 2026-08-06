<?php

declare(strict_types=1);

namespace Modules\Commission\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Modules\Commission\App\Enums\CommissionAdjustmentType;
use Modules\Commission\App\Models\CommissionAdjustment;

/**
 * @extends Factory<CommissionAdjustment>
 */
class CommissionAdjustmentFactory extends Factory
{
    protected $model = CommissionAdjustment::class;

    public function definition(): array
    {
        return [
            'tenant_id' => 1,
            'vendor_id' => 1,
            'order_id' => null,
            'order_item_id' => null,
            'refund_id' => null,
            'order_item_commission_id' => null,
            'type' => CommissionAdjustmentType::MANUAL->value,
            'currency_id' => 1,
            'amount' => '-5.00',
            'reason' => $this->faker->sentence(),
            'actor_id' => null,
            'actor_type' => null,
            'metadata' => null,
        ];
    }
}
