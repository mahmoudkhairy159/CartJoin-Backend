<?php

declare(strict_types=1);

namespace Modules\GiftCard\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\GiftCard\App\Enums\GiftCardStatus;
use Modules\GiftCard\App\Models\GiftCard;
use Modules\GiftCard\App\Models\GiftCardTransaction;
use Modules\GiftCard\App\Services\GiftCardLiabilityService;
use Modules\GiftCard\Tests\CreatesGiftCardFixtures;
use Tests\TestCase;

final class GiftCardLiabilityTest extends TestCase
{
    use CreatesGiftCardFixtures,RefreshDatabase;

    public function test_liability_is_grouped_by_currency_with_money_strings(): void
    {
        $card = $this->giftCardFixture('42.50');
        $this->recordIssuance($card, '42.50');
        $rows = app(GiftCardLiabilityService::class)->forTenant((int) $card->tenant_id);
        $this->assertCount(1, $rows);
        $row = $rows->first();
        $this->assertSame((int) $card->currency_id, $row['currency_id']);
        $this->assertSame('42.50', $row['issued']);
        $this->assertSame('42.50', $row['outstanding']);
        $this->assertSame('0.00', $row['reserved']);
        $this->assertSame('42.50', $row['available']);
        $this->assertSame('42.50', $row['aging']['0_30']);
    }

    public function test_platform_liability_pages_groups_and_keeps_summary_scoped(): void
    {
        $first = $this->giftCardFixture('42.50');
        $this->giftCardFixture('7.50', ['tenant_id' => $first->tenant_id, 'currency_id' => $first->currency_id]);
        $second = $this->giftCardFixture('15.00');
        $service = app(GiftCardLiabilityService::class);

        $unscoped = $service->overview(null, 1);
        $this->assertSame(['cards' => 3, 'tenants' => 2, 'currencies' => 2], $unscoped['summary']);
        $this->assertSame(2, $unscoped['pagination']['total']);
        $this->assertSame(2, $unscoped['pagination']['last_page']);
        $this->assertCount(1, $unscoped['rows']);
        $this->assertSame($first->tenant_id, $unscoped['rows']->first()['tenant_id']);

        $scoped = $service->overview((int) $second->tenant_id, 1);
        $this->assertSame(['cards' => 1, 'tenants' => 1, 'currencies' => 1], $scoped['summary']);
        $this->assertSame(1, $scoped['pagination']['total']);
        $this->assertSame('15.00', $scoped['rows']->first()['liability']);
    }

    public function test_cancelled_value_is_excluded_from_outstanding_liability(): void
    {
        $card = $this->giftCardFixture('30.00', ['lifecycle_status' => GiftCardStatus::CANCELLED->value, 'cancelled_at' => now()]);
        $this->recordIssuance($card, '30.00');
        $row = app(GiftCardLiabilityService::class)->forTenant((int) $card->tenant_id)->first();
        $this->assertSame('30.00', $row['issued']);
        $this->assertSame('0.00', $row['outstanding']);
    }

    private function recordIssuance(GiftCard $card, string $amount): void
    {
        GiftCardTransaction::factory()->create([
            'tenant_id' => $card->tenant_id,
            'gift_card_id' => $card->id,
            'currency_id' => $card->currency_id,
            'amount' => $amount,
            'balance_after' => $amount,
        ]);
    }
}
