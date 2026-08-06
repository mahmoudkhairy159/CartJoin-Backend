<?php

declare(strict_types=1);

namespace Modules\GiftCard\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Modules\GiftCard\App\Enums\GiftCardTransactionType;
use Modules\GiftCard\App\Models\GiftCardTransaction;

final class GiftCardTransactionFactory extends Factory
{
    protected $model = GiftCardTransaction::class;

    public function definition(): array
    {
        return ['tenant_id' => 1, 'gift_card_id' => 1, 'currency_id' => 1, 'type' => 1, 'entry_type' => GiftCardTransactionType::ACTIVATION_CREDIT->value, 'amount' => '100.00', 'balance_before' => '0.00', 'balance_after' => '100.00', 'idempotency_key' => $this->faker->uuid(), 'source_event_key' => $this->faker->uuid(), 'effective_at' => now()];
    }
}
