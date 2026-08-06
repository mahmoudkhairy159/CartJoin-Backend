<?php

declare(strict_types=1);

namespace Modules\SettlementPayout\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Modules\SettlementPayout\App\Enums\PayoutStatus;
use Modules\SettlementPayout\App\Models\Payout;

/**
 * @extends Factory<Payout>
 */
class PayoutFactory extends Factory
{
    protected $model = Payout::class;

    public function definition(): array
    {
        return [
            'tenant_id' => $this->faker->randomNumber(5, false),
            'vendor_id' => $this->faker->randomNumber(5, false),
            'settlement_id' => $this->faker->randomNumber(5, false),
            'payout_number' => 'PAY-'.$this->faker->unique()->randomNumber(6, true),
            'vendor_payout_account_id' => $this->faker->randomNumber(5, false),
            'currency_id' => $this->faker->randomNumber(2, false),
            'destination_snapshot' => ['provider' => 'bank', 'holder' => '****', 'reference' => '****'],
            'idempotency_key' => 'idem-'.$this->faker->unique()->uuid(),
            'amount' => $this->faker->randomFloat(2, 1, 1000),
            'provider' => 'bank',
            'status' => PayoutStatus::PENDING->value,
        ];
    }
}
