<?php

declare(strict_types=1);

namespace Modules\GiftCard\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Modules\GiftCard\App\Enums\GiftCardPolicyStatus;
use Modules\GiftCard\App\Enums\GiftCardType;
use Modules\GiftCard\App\Models\GiftCardPolicy;

final class GiftCardPolicyFactory extends Factory
{
    protected $model = GiftCardPolicy::class;

    public function definition(): array
    {
        return ['tenant_id' => 1, 'card_type' => GiftCardType::COMPENSATORY->value, 'minimum_amount' => '1.00', 'maximum_amount' => '10000.00', 'expiry_days' => null, 'purchase_refundable' => 1, 'stacking_enabled' => 1, 'maximum_cards_per_order' => 5, 'reservation_ttl_minutes' => 30, 'status' => GiftCardPolicyStatus::ACTIVE->value];
    }
}
