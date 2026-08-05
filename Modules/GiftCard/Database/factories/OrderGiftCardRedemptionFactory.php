<?php

declare(strict_types=1);

namespace Modules\GiftCard\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Modules\GiftCard\App\Models\OrderGiftCardRedemption;

final class OrderGiftCardRedemptionFactory extends Factory
{
    protected $model = OrderGiftCardRedemption::class;

    public function definition(): array
    {
        return ['tenant_id' => 1, 'order_id' => 1, 'gift_card_id' => 1, 'currency_id' => 1, 'gift_card_transaction_id' => 1, 'amount_used' => '25.00', 'restored_amount' => '0.00', 'allocation_metadata' => ['sequence' => 1]];
    }
}
