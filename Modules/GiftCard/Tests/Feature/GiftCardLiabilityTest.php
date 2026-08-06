<?php

declare(strict_types=1);

namespace Modules\GiftCard\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\GiftCard\App\Enums\GiftCardStatus;
use Modules\GiftCard\App\Services\GiftCardLiabilityService;
use Modules\GiftCard\Tests\CreatesGiftCardFixtures;
use Tests\TestCase;

final class GiftCardLiabilityTest extends TestCase
{
    use CreatesGiftCardFixtures,RefreshDatabase;

    public function test_liability_is_grouped_by_currency_with_money_strings(): void
    {
        $card = $this->giftCardFixture('42.50');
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

    public function test_cancelled_value_is_excluded_from_outstanding_liability(): void
    {
        $card = $this->giftCardFixture('30.00', ['lifecycle_status' => GiftCardStatus::CANCELLED->value, 'cancelled_at' => now()]);
        $row = app(GiftCardLiabilityService::class)->forTenant((int) $card->tenant_id)->first();
        $this->assertSame('30.00', $row['issued']);
        $this->assertSame('0.00', $row['outstanding']);
    }
}
