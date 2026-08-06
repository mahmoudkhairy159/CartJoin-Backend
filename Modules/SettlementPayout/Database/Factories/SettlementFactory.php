<?php

declare(strict_types=1);

namespace Modules\SettlementPayout\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Modules\SettlementPayout\App\Enums\SettlementStatus;
use Modules\SettlementPayout\App\Models\Settlement;

/**
 * @extends Factory<Settlement>
 */
class SettlementFactory extends Factory
{
    protected $model = Settlement::class;

    public function definition(): array
    {
        $start = now()->startOfMonth();

        return [
            'tenant_id' => $this->faker->randomNumber(5, false),
            'vendor_id' => $this->faker->randomNumber(5, false),
            'currency_id' => $this->faker->randomNumber(2, false),
            'settlement_number' => 'STL-'.$this->faker->unique()->randomNumber(6, true),
            'period_start' => $start,
            'period_end' => $start->copy()->endOfMonth(),
            'gross_amount' => '0.00',
            'commission_amount' => '0.00',
            'net_amount' => '0.00',
            'carry_forward_amount' => '0.00',
            'status' => SettlementStatus::GENERATING->value,
            'settings_snapshot' => null,
            'calculation_hash' => null,
        ];
    }

    public function closed(): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => SettlementStatus::CLOSED->value,
            'closed_at' => now(),
        ]);
    }
}
