<?php

declare(strict_types=1);

namespace Modules\GiftCard\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Modules\GiftCard\App\Enums\GiftCardReservationStatus;
use Modules\GiftCard\App\Models\GiftCardReservation;

final class GiftCardReservationFactory extends Factory
{
    protected $model = GiftCardReservation::class;

    public function definition(): array
    {
        return ['tenant_id' => 1, 'gift_card_id' => 1, 'currency_id' => 1, 'amount' => '25.00', 'status' => GiftCardReservationStatus::ACTIVE->value, 'idempotency_key' => $this->faker->uuid(), 'expires_at' => now()->addMinutes(30)];
    }

    public function consumed(): static
    {
        return $this->state(fn () => ['status' => GiftCardReservationStatus::CONSUMED->value, 'consumed_at' => now()]);
    }
}
