<?php

declare(strict_types=1);

namespace Modules\GiftCard\Tests;

use Illuminate\Support\Str;
use Modules\Currency\App\Models\Currency;
use Modules\GiftCard\App\Enums\GiftCardStatus;
use Modules\GiftCard\App\Enums\GiftCardType;
use Modules\GiftCard\App\Models\GiftCard;
use Modules\Tenant\App\Models\Tenant;

trait CreatesGiftCardFixtures
{
    protected function giftCardFixture(string $balance = '100.00', array $overrides = []): GiftCard
    {
        $tenant = Tenant::factory()->create();
        $currency = Currency::query()->create(['code' => strtoupper(fake()->unique()->lexify('???')), 'symbol' => '¤', 'exchange_rate' => '1.000000', 'is_active' => 1]);

        return GiftCard::query()->create($overrides + ['tenant_id' => $tenant->id, 'public_id' => (string) Str::uuid(), 'card_type' => GiftCardType::COMPENSATORY->value, 'code_digest' => hash('sha256', Str::uuid()->toString()), 'code_prefix' => 'GC01', 'code_last_four' => '1234', 'initial_balance' => $balance, 'current_balance' => $balance, 'currency_id' => $currency->id, 'lifecycle_status' => GiftCardStatus::ACTIVE->value, 'idempotency_key' => (string) Str::uuid(), 'activated_at' => now()]);
    }
}
