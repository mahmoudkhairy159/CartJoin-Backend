<?php

declare(strict_types=1);

namespace Modules\SettlementPayout\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Modules\SettlementPayout\App\Enums\SettlementLineType;
use Modules\SettlementPayout\App\Models\SettlementLine;

/**
 * @extends Factory<SettlementLine>
 */
class SettlementLineFactory extends Factory
{
    protected $model = SettlementLine::class;

    public function definition(): array
    {
        return [
            'tenant_id' => $this->faker->randomNumber(5, false),
            'settlement_id' => $this->faker->randomNumber(5, false),
            'vendor_id' => $this->faker->randomNumber(5, false),
            'currency_id' => $this->faker->randomNumber(2, false),
            'amount' => $this->faker->randomFloat(2, 1, 1000),
            'line_type' => SettlementLineType::COMMISSION->value,
            'source_event_key' => 'evt-'.$this->faker->unique()->uuid(),
            'effective_at' => now(),
            'description' => $this->faker->optional()->sentence(),
            'metadata' => null,
        ];
    }
}
