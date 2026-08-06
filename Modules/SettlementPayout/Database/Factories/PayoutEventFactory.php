<?php

declare(strict_types=1);

namespace Modules\SettlementPayout\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Modules\SettlementPayout\App\Enums\PayoutEventProcessingStatus;
use Modules\SettlementPayout\App\Enums\PayoutEventType;
use Modules\SettlementPayout\App\Models\PayoutEvent;

/**
 * @extends Factory<PayoutEvent>
 */
class PayoutEventFactory extends Factory
{
    protected $model = PayoutEvent::class;

    public function definition(): array
    {
        return [
            'tenant_id' => $this->faker->randomNumber(5, false),
            'payout_id' => $this->faker->randomNumber(5, false),
            'event_type' => $this->faker->randomElement(PayoutEventType::getValues()),
            'occurred_at' => now(),
            'payload' => null,
            'processing_status' => PayoutEventProcessingStatus::PROCESSED->value,
            'idempotency_key' => 'pevt-'.$this->faker->unique()->uuid(),
            'created_at' => now(),
        ];
    }
}
