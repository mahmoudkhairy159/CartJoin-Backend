<?php

declare(strict_types=1);

namespace Modules\GiftCard\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;
use Modules\GiftCard\App\Enums\GiftCardStatus;
use Modules\GiftCard\App\Enums\GiftCardType;
use Modules\GiftCard\App\Models\GiftCard;

final class GiftCardFactory extends Factory
{
    protected $model = GiftCard::class;

    public function definition(): array
    {
        return ['tenant_id' => 1, 'public_id' => (string) Str::uuid(), 'card_type' => GiftCardType::COMPENSATORY->value, 'code_digest' => hash('sha256', $this->faker->uuid()), 'code_prefix' => 'GC01', 'code_last_four' => $this->faker->numerify('####'), 'initial_balance' => '100.00', 'current_balance' => '100.00', 'currency_id' => 1, 'lifecycle_status' => GiftCardStatus::ACTIVE->value, 'idempotency_key' => $this->faker->uuid(), 'activated_at' => now()];
    }

    public function depleted(): static
    {
        return $this->state(fn () => ['current_balance' => '0.00', 'lifecycle_status' => GiftCardStatus::DEPLETED->value, 'depleted_at' => now()]);
    }

    public function suspended(): static
    {
        return $this->state(fn () => ['lifecycle_status' => GiftCardStatus::SUSPENDED->value, 'suspended_at' => now()]);
    }
}
