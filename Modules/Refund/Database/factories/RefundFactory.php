<?php

declare(strict_types=1);

namespace Modules\Refund\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Modules\Refund\App\Models\Refund;

/**
 * @extends Factory<Refund>
 */
class RefundFactory extends Factory
{
    protected $model = Refund::class;

    public function definition(): array
    {
        return [
            'tenant_id' => 1,
            'payment_id' => null,
            'order_id' => 1,
            'provider_refund_id' => null,
            'amount' => $this->faker->randomFloat(2, 1, 100),
            'currency_id' => 1,
            'reason' => $this->faker->optional()->sentence(),
            'status' => 1, // PENDING
        ];
    }
}
