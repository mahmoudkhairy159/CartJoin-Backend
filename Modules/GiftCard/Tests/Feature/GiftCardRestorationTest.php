<?php

declare(strict_types=1);

namespace Modules\GiftCard\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Modules\GiftCard\App\Enums\GiftCardTransactionType;
use Modules\GiftCard\App\Models\OrderGiftCardRedemption;
use Modules\GiftCard\App\Services\GiftCardRestorationService;
use Modules\GiftCard\Tests\CreatesGiftCardFixtures;
use Tests\TestCase;

final class GiftCardRestorationTest extends TestCase
{
    use CreatesGiftCardFixtures,RefreshDatabase;

    public function test_restoration_cannot_exceed_original_redemption(): void
    {
        $card = $this->giftCardFixture('75.00');
        $redemption = OrderGiftCardRedemption::query()->create(['tenant_id' => $card->tenant_id, 'order_id' => 1, 'gift_card_id' => $card->id, 'currency_id' => $card->currency_id, 'amount_used' => '25.00', 'restored_amount' => '0.00']);
        $this->expectException(ValidationException::class);
        app(GiftCardRestorationService::class)->restore((int) $card->tenant_id, (int) $redemption->id, '25.01', 'too-much');
    }

    public function test_same_partial_restoration_keeps_ledger_and_allocation_in_sync(): void
    {
        $card = $this->giftCardFixture('75.00');
        $redemption = OrderGiftCardRedemption::query()->create([
            'tenant_id' => $card->tenant_id,
            'order_id' => 1,
            'gift_card_id' => $card->id,
            'currency_id' => $card->currency_id,
            'amount_used' => '25.00',
            'restored_amount' => '0.00',
        ]);
        $service = app(GiftCardRestorationService::class);
        $service->restore((int) $card->tenant_id, (int) $redemption->id, '5.00', 'stable-refund-credit');
        $service->restore((int) $card->tenant_id, (int) $redemption->id, '5.00', 'stable-refund-credit');

        self::assertSame('80.00', (string) $card->fresh()->current_balance);
        self::assertSame('5.00', (string) $redemption->fresh()->restored_amount);
        self::assertSame(1, $card->transactions()->where('entry_type', GiftCardTransactionType::RESTORATION_CREDIT->value)->count());
    }
}
