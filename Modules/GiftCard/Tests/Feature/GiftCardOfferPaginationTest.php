<?php

declare(strict_types=1);

namespace Modules\GiftCard\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Modules\GiftCard\App\Enums\GiftCardPolicyStatus;
use Modules\GiftCard\App\Enums\GiftCardType;
use Modules\GiftCard\App\Models\GiftCardOffer;
use Modules\GiftCard\App\Models\GiftCardPolicy;
use Modules\GiftCard\Tests\CreatesGiftCardFixtures;
use Modules\Tenant\App\Models\TenantSetting;
use Modules\User\App\Models\User;
use Tests\TestCase;

final class GiftCardOfferPaginationTest extends TestCase
{
    use CreatesGiftCardFixtures, RefreshDatabase;

    public function test_customer_offer_pages_count_only_purchasable_offers_in_the_current_store(): void
    {
        config()->set([
            'tenancy.enabled' => true,
            'giftcard.purchases_enabled' => true,
            'giftcard.delivery_mailer' => 'smtp',
            'mail.mailers.smtp.transport' => 'smtp',
        ]);
        $card = $this->giftCardFixture();
        $otherCard = $this->giftCardFixture();
        $tenantId = (int) $card->tenant_id;
        $currencyId = (int) $card->currency_id;
        $customer = User::factory()->create(['tenant_id' => $tenantId]);
        TenantSetting::query()->updateOrCreate(['tenant_id' => $tenantId], ['currency_id' => $currencyId]);
        GiftCardPolicy::query()->create([
            'tenant_id' => $tenantId,
            'card_type' => GiftCardType::PURCHASED,
            'status' => GiftCardPolicyStatus::ACTIVE,
            'minimum_amount' => '10.00',
            'maximum_amount' => '50.00',
            'denominations' => ['5.00', '15.00', '25.00'],
        ]);
        $offer = fn (string $amount, array $overrides = []) => GiftCardOffer::query()->create($overrides + [
            'tenant_id' => $tenantId,
            'public_id' => (string) Str::uuid(),
            'currency_id' => $currencyId,
            'name' => 'Digital gift card',
            'amount' => $amount,
            'status' => GiftCardPolicyStatus::ACTIVE,
        ]);
        $offer('5.00');
        $offer('10.00');
        $offer('15.00', ['currency_id' => $otherCard->currency_id]);
        $offer('15.00', ['status' => GiftCardPolicyStatus::INACTIVE]);
        $offer('15.00');
        $second = $offer('25.00');
        $offer('25.00', ['tenant_id' => $otherCard->tenant_id]);

        $this->actingAs($customer, 'user-api')
            ->withHeader('X-Tenant-ID', (string) $tenantId)
            ->getJson('/api/user/v1/gift-card-offers?per_page=1&page=2')
            ->assertOk()
            ->assertJsonCount(1, 'data.data')
            ->assertJsonPath('data.data.0.public_id', $second->public_id)
            ->assertJsonPath('data.pagination.mode', 'offset')
            ->assertJsonPath('data.pagination.current_page', 2)
            ->assertJsonPath('data.pagination.last_page', 2)
            ->assertJsonPath('data.pagination.total', 2);

        $this->getJson('/api/user/v1/gift-card-offers?per_page=1000')
            ->assertOk()
            ->assertJsonPath('data.pagination.per_page', 100);
    }
}
